<?php

namespace App\Services;

use App\Models\Company;
use App\Models\Opportunity;
use App\Models\PipelineStage;
use App\Models\Product;
use App\Models\Showcase;
use App\Models\Task;
use App\Models\Workspace;
use App\Support\ApproachMessage;
use App\Tenancy\CurrentWorkspace;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Acompanhamento da prospeccao: marca "contato feito" (agenda os follow-ups) e "cliente respondeu" (para a
 * cadencia), e cria a tarefa "quente" quando o lead abre a apresentacao. O envio da mensagem continua humano:
 * cada tarefa leva a mensagem pronta para copiar ou abrir no WhatsApp.
 */
final class OutreachService
{
    /** dias apos o primeiro contato => passo da cadencia. */
    public const CADENCE = [[2, 'raiox'], [4, 'video'], [7, 'ajuda'], [12, 'encerramento']];

    private const STEP_TITLES = ['raiox' => 'enviar o diagnóstico', 'video' => 'oferecer o vídeo', 'ajuda' => 'oferecer ajuda ou demonstração', 'encerramento' => 'encerrar com gentileza'];

    /** Etapas do funil em ordem; so avancamos, nunca voltamos uma oportunidade que ja evoluiu. */
    private const ORDER = ['novo', 'qualificado', 'em_analise', 'demonstracao_pronta', 'contato_realizado', 'em_negociacao', 'proposta_enviada'];

    public function __construct(
        private readonly OpportunityService $opportunities,
        private readonly QuickProposalService $quick,
        private readonly IntelligenceService $intelligence,
        private readonly ShowcaseService $showcases,
        private readonly CurrentWorkspace $current,
        private readonly AuditLogger $audit,
    ) {
    }

    /** @return array<string,mixed> */
    public function markContacted(Company $company, string $channel = 'whatsapp'): array
    {
        $this->guard($company);
        $product = $this->quick->topProduct($company);
        if ($product === null) {
            $this->intelligence->refresh($company); // lead ainda sem recomendacao: calcula antes de desistir
            $product = $this->quick->topProduct($company);
        }
        if ($product === null) {
            throw ValidationException::withMessages(['product_id' => 'Defina o segmento da empresa ou escolha um produto no catálogo antes de agendar os follow-ups.']);
        }

        return DB::transaction(function () use ($company, $channel, $product) {
            $opportunity = $this->opportunity($company, $product);
            $this->advance($opportunity, 'contato_realizado');

            $first = $company->contacted_at === null;
            $company->forceFill(['contacted_at' => $company->contacted_at ?? now(), 'contact_channel' => $company->contact_channel ?? $channel])->save();
            $opportunity->forceFill(['last_interaction_at' => now()])->save();

            $created = 0;
            if ($company->replied_at === null && ! Task::query()->where('company_id', $company->id)->where('kind', 'cadence')->whereNull('completed_at')->exists()) {
                $created = $this->scheduleCadence($company, $product, $opportunity);
            }
            $this->audit->record('outreach.contacted', $company, ['channel' => $channel, 'first' => $first, 'tasks' => $created]);

            return ['contacted_at' => $company->contacted_at->toIso8601String(), 'tasks_created' => $created, 'opportunity_id' => $opportunity->id];
        });
    }

    /** @return array<string,mixed> */
    public function markReplied(Company $company): array
    {
        $this->guard($company);

        return DB::transaction(function () use ($company) {
            $company->forceFill(['replied_at' => $company->replied_at ?? now(), 'contacted_at' => $company->contacted_at ?? now()])->save();
            $closed = Task::query()->where('company_id', $company->id)->whereIn('kind', ['cadence', 'hot'])->whereNull('completed_at')->update(['completed_at' => now()]);

            $opportunity = Opportunity::query()->where('company_id', $company->id)->where('status', 'open')->latest('id')->first();
            if ($opportunity) {
                $this->advance($opportunity, 'em_negociacao');
                $opportunity->forceFill(['last_interaction_at' => now()])->save();
            }
            $this->audit->record('outreach.replied', $company, ['tasks_closed' => $closed]);

            return ['replied_at' => $company->replied_at->toIso8601String(), 'tasks_closed' => $closed];
        });
    }

    /** Lead abriu a apresentacao e ainda nao respondeu: tarefa para ligar/chamar agora (uma por empresa). */
    public function onShowcaseOpened(Showcase $showcase): void
    {
        $company = Company::query()->find($showcase->company_id);
        if ($company === null || $company->do_not_contact || $company->replied_at !== null) {
            return;
        }
        if (Task::query()->where('company_id', $company->id)->where('kind', 'hot')->whereNull('completed_at')->exists()) {
            return;
        }
        $product = Product::query()->find($showcase->product_id);
        if ($product === null) {
            return;
        }
        $sender = Workspace::query()->find($showcase->workspace_id)?->name;

        Task::create([
            'company_id' => $company->id,
            'opportunity_id' => Opportunity::query()->where('company_id', $company->id)->where('status', 'open')->latest('id')->value('id'),
            'assigned_to' => $showcase->created_by,
            'title' => "Quente: {$company->name} abriu a apresentação. Chame agora",
            'due_at' => now(),
            'kind' => 'hot',
            'message' => ApproachMessage::afterViewed($company, $product, $sender),
        ]);
    }

    private function guard(Company $company): void
    {
        if ($company->do_not_contact) {
            throw ValidationException::withMessages(['company_id' => 'Esta empresa pediu para não ser contatada.']);
        }
    }

    private function opportunity(Company $company, Product $product): Opportunity
    {
        return Opportunity::query()->where('company_id', $company->id)->where('status', 'open')->latest('id')->first()
            ?? $this->opportunities->create([
                'company_id' => $company->id,
                'product_id' => $product->id,
                'title' => "{$product->name} — {$company->name}",
                'source' => 'outreach',
                'next_action' => 'Follow-up',
            ], true);
    }

    private function advance(Opportunity $opportunity, string $key): void
    {
        $current = array_search($opportunity->stage?->key, self::ORDER, true);
        $target = array_search($key, self::ORDER, true);
        if ($current !== false && $current >= $target) {
            return;
        }
        $stage = PipelineStage::query()->where('pipeline_id', $opportunity->pipeline_id)->where('key', $key)->first();
        if ($stage !== null) {
            $this->opportunities->moveStage($opportunity, $stage->id, null);
        }
    }

    private function scheduleCadence(Company $company, Product $product, Opportunity $opportunity): int
    {
        $sender = Workspace::query()->find($this->current->id())?->name;
        $showcase = $this->showcases->create($company, $product);
        $hasVideo = ! empty($product->partner['video_url']);

        foreach (self::CADENCE as $i => [$days, $step]) {
            Task::create([
                'company_id' => $company->id,
                'opportunity_id' => $opportunity->id,
                'assigned_to' => $this->current->userId(),
                'title' => "Follow-up D+{$days}: ".self::STEP_TITLES[$step]." · {$company->name}",
                'due_at' => $this->businessMorning($days),
                'kind' => 'cadence',
                'cadence_step' => $i + 1,
                'message' => ApproachMessage::cadence($step, $company, $product, $step === 'raiox' ? $showcase->url() : null, $sender, $hasVideo),
            ]);
        }

        return count(self::CADENCE);
    }

    /** Daqui a N dias, as 9h de Brasilia (12h UTC); domingo vira segunda. */
    private function businessMorning(int $days): Carbon
    {
        $date = now()->addDays($days)->utc()->setTime(12, 0);

        return $date->isSunday() ? $date->addDay() : $date;
    }
}
