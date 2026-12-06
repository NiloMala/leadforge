<?php

namespace App\Services;

use App\Exceptions\DuplicateOpportunity;
use App\Models\Note;
use App\Models\Opportunity;
use App\Models\OpportunityEvent;
use App\Models\Pipeline;
use App\Models\PipelineStage;
use App\Tenancy\CurrentWorkspace;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Regras do CRM. Mudancas de etapa so ocorrem por acao explicita de um usuario autorizado:
 * texto inferido por IA nunca move uma oportunidade.
 */
final class OpportunityService
{
    public function __construct(private readonly AuditLogger $audit, private readonly CurrentWorkspace $current)
    {
    }

    public function defaultPipeline(): Pipeline
    {
        return Pipeline::query()->with('stages')->where('is_default', true)->firstOrFail();
    }

    /** @param array<string,mixed> $data @throws DuplicateOpportunity */
    public function create(array $data, bool $confirmDuplicate = false): Opportunity
    {
        $pipeline = $this->defaultPipeline();
        $first = $pipeline->stages->firstWhere('kind', 'open');

        $duplicate = Opportunity::query()
            ->where('company_id', $data['company_id'])
            ->where('status', 'open')
            ->when(
                $data['product_id'] ?? null,
                fn ($q, $product) => $q->where('product_id', $product),
                fn ($q) => $q->whereNull('product_id')
            )->first();
        if ($duplicate && ! $confirmDuplicate) {
            throw new DuplicateOpportunity($duplicate->id);
        }

        return DB::transaction(function () use ($data, $pipeline, $first) {
            $opportunity = Opportunity::create([
                'company_id' => $data['company_id'],
                'product_id' => $data['product_id'] ?? null,
                'owner_id' => $data['owner_id'] ?? $this->current->userId(),
                'title' => $data['title'],
                'estimated_value_cents' => $data['estimated_value_cents'] ?? null,
                'probability' => $data['probability'] ?? null,
                'expected_close_date' => $data['expected_close_date'] ?? null,
                'next_action' => $data['next_action'] ?? null,
                'source' => $data['source'] ?? null,
                'pipeline_id' => $pipeline->id,
                'stage_id' => $first->id,
                'status' => 'open',
            ]);
            $this->event($opportunity, 'created', ['stage' => $first->name]);
            $this->audit->record('opportunity.created', $opportunity);

            return $opportunity;
        });
    }

    /** @param array<string,mixed> $data */
    public function update(Opportunity $opportunity, array $data): Opportunity
    {
        $opportunity->fill($data);
        $changed = array_keys($opportunity->getDirty());
        if ($changed === []) {
            return $opportunity;
        }

        return DB::transaction(function () use ($opportunity, $changed) {
            $opportunity->save();
            $this->event($opportunity, 'updated', ['fields' => $changed]);
            $this->audit->record('opportunity.updated', $opportunity, ['fields' => $changed]);

            return $opportunity;
        });
    }

    public function moveStage(Opportunity $opportunity, int $stageId, ?string $lostReason): Opportunity
    {
        $stage = PipelineStage::query()
            ->where('pipeline_id', $opportunity->pipeline_id)
            ->findOrFail($stageId);

        if ($stage->kind === 'lost' && blank($lostReason)) {
            throw ValidationException::withMessages(['lost_reason' => 'Informe o motivo da perda.']);
        }

        return DB::transaction(function () use ($opportunity, $stage, $lostReason) {
            $from = $opportunity->stage;
            $opportunity->forceFill([
                'stage_id' => $stage->id,
                'status' => $stage->kind,
                'closed_at' => $stage->kind === 'open' ? null : now(),
                'lost_reason' => $stage->kind === 'lost' ? $lostReason : null,
            ])->save();

            $this->event($opportunity, 'stage_changed', ['from' => $from?->name, 'to' => $stage->name, 'lost_reason' => $lostReason]);
            $this->audit->record('opportunity.stage_changed', $opportunity, ['from' => $from?->key, 'to' => $stage->key]);

            return $opportunity;
        });
    }

    public function addNote(Opportunity $opportunity, string $body): Note
    {
        return DB::transaction(function () use ($opportunity, $body) {
            $note = Note::create(['opportunity_id' => $opportunity->id, 'user_id' => $this->current->userId(), 'body' => $body]);
            $opportunity->forceFill(['last_interaction_at' => now()])->save();
            $this->event($opportunity, 'note_added', ['note_id' => $note->id]);

            return $note;
        });
    }

    /** @param array<string,mixed> $data */
    private function event(Opportunity $opportunity, string $type, array $data = []): void
    {
        OpportunityEvent::create([
            'opportunity_id' => $opportunity->id,
            'user_id' => $this->current->userId(),
            'type' => $type,
            'data' => $data ?: null,
        ]);
    }
}
