<?php

namespace App\Services;

use App\Models\Opportunity;
use App\Models\PipelineStage;
use App\Models\Proposal;
use App\Models\ProposalAcceptance;
use App\Models\ProposalVersion;
use App\Sales\ProposalContent;
use App\Tenancy\CurrentWorkspace;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Ciclo da proposta (PRD secao 12): rascunho -> enviada (versao travada + link seguro) -> aceita/recusada.
 * Versao enviada e imutavel: editar depois de enviar cria a versao seguinte e revoga o link anterior.
 * Mover o funil so ocorre por acao explicita (enviar) ou por aceite do cliente, nunca por inferencia.
 */
final class ProposalService
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly CurrentWorkspace $current,
        private readonly OpportunityService $opportunities,
        private readonly OrderService $orders,
    ) {
    }

    /** @param array<string,mixed> $data */
    public function create(array $data): Proposal
    {
        $built = ProposalContent::build($data['content']);

        return DB::transaction(function () use ($data, $built) {
            $proposal = Proposal::create([
                'company_id' => $data['company_id'],
                'opportunity_id' => $data['opportunity_id'] ?? null,
                'created_by' => $this->current->userId(),
                'number' => $this->nextNumber(),
                'title' => $data['title'],
                'status' => 'draft',
                'current_version' => 1,
                'valid_until' => $data['valid_until'] ?? null,
            ]);
            $this->storeVersion($proposal, 1, $built);
            $this->audit->record('proposal.created', $proposal, ['number' => $proposal->number]);

            return $proposal;
        });
    }

    /**
     * Rascunho: edita a versao atual no lugar. Enviada/recusada: abre a versao seguinte e revoga o link
     * (o aceite so vale para o conteudo exato que o cliente viu). Aceita/cancelada: bloqueada.
     *
     * @param array<string,mixed> $data
     */
    public function update(Proposal $proposal, array $data): Proposal
    {
        if (in_array($proposal->status, ['accepted', 'canceled'], true)) {
            throw ValidationException::withMessages(['status' => 'Esta proposta nao pode mais ser alterada.']);
        }

        return DB::transaction(function () use ($proposal, $data) {
            $newVersion = false;
            if (isset($data['content'])) {
                $built = ProposalContent::build($data['content']);
                $current = $proposal->currentVersion();
                if ($current->isLocked()) {
                    $proposal->current_version = $current->version + 1;
                    $this->storeVersion($proposal, $proposal->current_version, $built);
                    $newVersion = true;
                } else {
                    $current->forceFill([
                        'content' => $built['content'],
                        'one_time_cents' => $built['one_time_cents'],
                        'recurring_cents' => $built['recurring_cents'],
                        'discount_cents' => $built['discount_cents'],
                    ])->save();
                }
            }
            foreach (['title', 'valid_until'] as $field) {
                if (array_key_exists($field, $data)) {
                    $proposal->{$field} = $data[$field];
                }
            }
            if ($newVersion) {
                $proposal->forceFill([
                    'status' => 'draft', 'token_hash' => null, 'token_revoked_at' => now(),
                    'declined_at' => null, 'decline_reason' => null,
                ]);
            }
            $proposal->save();
            $this->audit->record('proposal.updated', $proposal, ['version' => $proposal->current_version, 'new_version' => $newVersion]);

            return $proposal;
        });
    }

    /**
     * Trava a versao atual e emite o link publico. O token so existe nesta resposta; guardamos apenas o hash.
     *
     * @return array{0:Proposal,1:string} proposta e token em claro
     */
    public function send(Proposal $proposal): array
    {
        if (! in_array($proposal->status, ['draft', 'sent'], true)) {
            throw ValidationException::withMessages(['status' => 'Somente propostas em rascunho ou enviadas podem gerar link.']);
        }

        return DB::transaction(function () use ($proposal) {
            $version = $proposal->currentVersion();
            if (! $version->isLocked()) {
                $version->forceFill([
                    'content_hash' => hash('sha256', json_encode([$version->content, $version->one_time_cents, $version->recurring_cents, $version->discount_cents])),
                    'locked_at' => now(),
                ])->save();
            }

            $token = Str::random(48);
            $proposal->forceFill([
                'status' => 'sent',
                'token_hash' => hash('sha256', $token),
                'token_revoked_at' => null,
                'sent_at' => now(),
                'valid_until' => $proposal->valid_until ?? now()->addDays((int) config('leadforge.proposals.default_validity_days', 15))->toDateString(),
            ])->save();

            $this->advanceFunnel($proposal, 'proposta_enviada');
            $this->audit->record('proposal.sent', $proposal, ['version' => $proposal->current_version]);

            return [$proposal, $token];
        });
    }

    public function revokeLink(Proposal $proposal): Proposal
    {
        if ($proposal->status !== 'sent') {
            throw ValidationException::withMessages(['status' => 'Nao ha link ativo para revogar.']);
        }
        $proposal->forceFill(['token_hash' => null, 'token_revoked_at' => now(), 'status' => 'draft'])->save();
        $this->audit->record('proposal.link_revoked', $proposal);

        return $proposal;
    }

    public function cancel(Proposal $proposal): Proposal
    {
        if (in_array($proposal->status, ['accepted', 'canceled'], true)) {
            throw ValidationException::withMessages(['status' => 'Esta proposta ja esta encerrada.']);
        }
        $proposal->forceFill(['status' => 'canceled', 'canceled_at' => now(), 'token_hash' => null, 'token_revoked_at' => now()])->save();
        $this->audit->record('proposal.canceled', $proposal);

        return $proposal;
    }

    /**
     * Aceite do cliente (rota publica, dentro do contexto do workspace). Idempotente: repetir devolve o
     * mesmo pedido. Cria o pedido e fecha a oportunidade como ganha.
     *
     * @param array{name:string,email:string,ip:?string,user_agent:?string} $who
     */
    public function accept(Proposal $proposal, array $who): Proposal
    {
        if ($proposal->status === 'accepted') {
            return $proposal;
        }
        $this->assertOpenForResponse($proposal);

        return DB::transaction(function () use ($proposal, $who) {
            $version = $proposal->currentVersion();
            ProposalAcceptance::create([
                'proposal_id' => $proposal->id,
                'version' => $version->version,
                'name' => $who['name'],
                'email' => $who['email'],
                'ip_address' => $who['ip'],
                'user_agent' => $who['user_agent'] ? mb_substr($who['user_agent'], 0, 255) : null,
                'content_hash' => (string) $version->content_hash,
                'accepted_at' => now(),
            ]);
            $proposal->forceFill(['status' => 'accepted', 'accepted_at' => now()])->save();
            $order = $this->orders->createFromProposal($proposal, $version);
            $this->advanceFunnel($proposal, 'ganho');
            $this->audit->record('proposal.accepted', $proposal, ['version' => $version->version, 'order_id' => $order->id]);

            return $proposal;
        });
    }

    public function decline(Proposal $proposal, ?string $reason): Proposal
    {
        if ($proposal->status === 'declined') {
            return $proposal;
        }
        $this->assertOpenForResponse($proposal);
        $proposal->forceFill(['status' => 'declined', 'declined_at' => now(), 'decline_reason' => $reason ? mb_substr($reason, 0, 300) : null])->save();
        $this->audit->record('proposal.declined', $proposal);

        return $proposal;
    }

    private function assertOpenForResponse(Proposal $proposal): void
    {
        if ($proposal->status !== 'sent') {
            throw ValidationException::withMessages(['status' => 'Esta proposta nao esta aberta para resposta.']);
        }
        if ($proposal->isExpired()) {
            throw ValidationException::withMessages(['status' => 'O prazo de validade desta proposta terminou.']);
        }
    }

    /** @param array{content:array<string,mixed>,one_time_cents:int,recurring_cents:int,discount_cents:int} $built */
    private function storeVersion(Proposal $proposal, int $number, array $built): ProposalVersion
    {
        return ProposalVersion::create([
            'proposal_id' => $proposal->id,
            'version' => $number,
            'content' => $built['content'],
            'one_time_cents' => $built['one_time_cents'],
            'recurring_cents' => $built['recurring_cents'],
            'discount_cents' => $built['discount_cents'],
            'created_by' => $this->current->userId(),
        ]);
    }

    private function nextNumber(): string
    {
        $last = Proposal::query()->orderByDesc('id')->value('number');
        $n = $last ? ((int) substr((string) $last, 2)) + 1 : 1;

        return 'P-'.str_pad((string) $n, 4, '0', STR_PAD_LEFT);
    }

    /** Move a oportunidade vinculada para a etapa $key, apenas se ela estiver aberta e ainda antes dela. */
    private function advanceFunnel(Proposal $proposal, string $key): void
    {
        if ($proposal->opportunity_id === null) {
            return;
        }
        $opportunity = Opportunity::query()->with('stage')->find($proposal->opportunity_id);
        if ($opportunity === null || $opportunity->status !== 'open') {
            return;
        }
        $target = PipelineStage::query()->where('pipeline_id', $opportunity->pipeline_id)->where('key', $key)->first();
        if ($target === null || ($target->kind === 'open' && $opportunity->stage && $opportunity->stage->position >= $target->position)) {
            return;
        }
        $this->opportunities->moveStage($opportunity, $target->id, null);
    }
}
