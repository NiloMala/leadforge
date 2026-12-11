<?php

namespace App\Services;

use App\Models\Company;
use App\Models\CreditLedgerEntry;
use App\Models\Opportunity;
use App\Models\OpportunityEvent;
use App\Models\OpportunityScore;
use App\Models\User;
use App\Models\PipelineStage;
use App\Models\Search;
use App\Models\SiteAudit;
use App\Models\Task;
use App\Models\UsageEvent;
use App\Support\BusinessPeriod;
use Carbon\CarbonInterface;

/** Metricas observadas a partir dos registros de origem (nada estimado). MRR/churn ainda nao existem. */
final class DashboardMetrics
{
    public function __construct(private readonly CreditService $credits)
    {
    }

    /** @return array<string,mixed> */
    public function build(CarbonInterface $from, CarbonInterface $to): array
    {
        $byStatus = Company::query()->selectRaw('status, count(*) as c')->groupBy('status')->pluck('c', 'status');

        $closedInPeriod = fn () => Opportunity::query()->whereBetween('closed_at', [$from, $to]);
        $won = $closedInPeriod()->where('status', 'won');
        $wonCount = (clone $won)->count();
        $lostCount = $closedInPeriod()->where('status', 'lost')->count();

        $stageAgg = Opportunity::query()
            ->selectRaw('stage_id, count(*) as c, coalesce(sum(estimated_value_cents), 0) as v')
            ->groupBy('stage_id')->get()->keyBy('stage_id');

        $stages = PipelineStage::query()->orderBy('pipeline_id')->orderBy('position')->get()
            ->map(fn (PipelineStage $s) => [
                'stage_id' => $s->id,
                'name' => $s->name,
                'kind' => $s->kind,
                'count' => (int) ($stageAgg[$s->id]->c ?? 0),
                'value_cents' => (int) ($stageAgg[$s->id]->v ?? 0),
            ])->values();

        $open = Opportunity::query()->where('status', 'open');

        return [
            'period' => ['from' => BusinessPeriod::date($from), 'to' => BusinessPeriod::date($to)],
            'contains_demo_data' => Company::query()->where('is_demo', true)->exists(),
            'companies' => [
                'total' => (int) $byStatus->sum(),
                'new_in_period' => Company::query()->whereBetween('created_at', [$from, $to])->count(),
                'by_status' => [
                    'new' => (int) ($byStatus['new'] ?? 0),
                    'qualified' => (int) ($byStatus['qualified'] ?? 0),
                    'disqualified' => (int) ($byStatus['disqualified'] ?? 0),
                ],
            ],
            'searches' => ['count_in_period' => Search::query()->where('kind', 'search')->whereBetween('created_at', [$from, $to])->count()],
            'audits' => ['count_in_period' => SiteAudit::query()->whereBetween('created_at', [$from, $to])->count()],
            'opportunities' => [
                'open_count' => (clone $open)->count(),
                'open_value_cents' => (int) (clone $open)->sum('estimated_value_cents'),
                'won_count' => $wonCount,
                'won_value_cents' => (int) $won->sum('estimated_value_cents'),
                'lost_count' => $lostCount,
                'win_rate' => ($wonCount + $lostCount) > 0 ? round($wonCount / ($wonCount + $lostCount), 4) : null,
                'by_stage' => $stages,
            ],
            'tasks' => ['overdue' => Task::query()->whereNull('completed_at')->where('due_at', '<', now())->count()],
            'credits' => [
                'available' => $this->credits->available(),
                'consumed_in_period' => abs((int) CreditLedgerEntry::query()->where('type', 'debit')->whereBetween('created_at', [$from, $to])->sum('amount')),
            ],
            'usage' => $this->usage($from, $to),
            'top_scores' => $this->topScores(),
            'upcoming_tasks' => $this->upcomingTasks(),
            'recent_activity' => $this->recentActivity(),
        ];
    }

    /** @return list<array<string,mixed>> */
    private function topScores(): array
    {
        $latestIds = OpportunityScore::query()->selectRaw('max(id)')->groupBy('company_id');

        return OpportunityScore::query()->with('company:id,name,city,state,segment,is_demo')
            ->whereIn('id', $latestIds)->orderByDesc('score')->limit(5)->get()
            ->map(fn (OpportunityScore $s) => [
                'company_id' => $s->company_id,
                'name' => $s->company?->name,
                'city' => $s->company?->city,
                'state' => $s->company?->state,
                'segment' => $s->company?->segment,
                'is_demo' => (bool) $s->company?->is_demo,
                'score' => $s->score,
                'coverage' => $s->coverage,
                'band' => $s->band,
                'incomplete' => $s->incomplete,
            ])->values()->all();
    }

    /** @return list<array<string,mixed>> */
    private function upcomingTasks(): array
    {
        return Task::query()->with(['opportunity', 'assignee'])->whereNull('completed_at')
            ->orderByRaw('due_at is null')->orderBy('due_at')->limit(5)->get()
            ->map(fn (Task $t) => [
                'id' => $t->id,
                'title' => $t->title,
                'due_at' => $t->due_at?->toIso8601String(),
                'opportunity' => $t->opportunity?->only(['id', 'title']),
                'assignee' => $t->assignee?->only(['id', 'name']),
            ])->values()->all();
    }

    /** @return list<array<string,mixed>> */
    private function recentActivity(): array
    {
        $events = OpportunityEvent::query()->latest('id')->limit(8)->get();
        $opportunities = Opportunity::query()->select(['id', 'title'])
            ->whereIn('id', $events->pluck('opportunity_id'))->get()->keyBy('id');
        $users = User::query()->select(['id', 'name'])
            ->whereIn('id', $events->pluck('user_id')->filter())->get()->keyBy('id');

        return $events->map(fn (OpportunityEvent $e) => [
            'type' => $e->type,
            'opportunity' => $opportunities[$e->opportunity_id] ?? null,
            'user' => $users[$e->user_id] ?? null,
            'data' => $e->data,
            'created_at' => $e->created_at?->toIso8601String(),
        ])->values()->all();
    }

    /** @return list<array<string,mixed>> */
    public function usage(CarbonInterface $from, CarbonInterface $to): array
    {
        return UsageEvent::query()
            ->selectRaw('kind, sum(units) as units, sum(credits) as credits, sum(cost_cents) as cost_cents')
            ->whereBetween('created_at', [$from, $to])
            ->groupBy('kind')->get()
            ->map(fn ($r) => [
                'kind' => $r->kind,
                'units' => (int) $r->units,
                'credits' => (int) $r->credits,
                'cost_cents' => (int) $r->cost_cents,
            ])->values()->all();
    }
}
