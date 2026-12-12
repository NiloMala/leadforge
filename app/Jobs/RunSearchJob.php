<?php

namespace App\Jobs;

use App\Models\Search;
use App\Models\SearchResult;
use App\Models\Workspace;
use App\Services\AuditLogger;
use App\Services\AutoAuditService;
use App\Services\CompanyIngestor;
use App\Services\CreditService;
use App\Services\ProviderRegistry;
use App\Tenancy\CurrentWorkspace;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/** Executa uma pesquisa de empresas fora da requisicao. Idempotente; reserva e liberada em falha. */
class RunSearchJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 120;

    /** @return list<int> */
    public function backoff(): array
    {
        return [10, 60];
    }

    public function __construct(public int $workspaceId, public int $searchId)
    {
    }

    public function handle(CurrentWorkspace $current, ProviderRegistry $providers, CompanyIngestor $ingestor, CreditService $credits, AuditLogger $audit): void
    {
        $current->run(Workspace::query()->findOrFail($this->workspaceId), function () use ($providers, $ingestor, $credits, $audit) {
            $search = Search::query()->find($this->searchId);
            if (! $search || ! in_array($search->status, ['queued', 'running'], true)) {
                return;
            }

            $search->update(['status' => 'running', 'started_at' => $search->started_at ?? now(), 'error' => null]);
            SearchResult::query()->where('search_id', $search->id)->delete();

            $provider = $providers->search($search->provider);
            $rows = $provider->search($search->filters ?? [], (int) $search->result_limit);
            foreach ($rows as $row) {
                $ingestor->ingestInto($search, $row, $provider->key(), 'observed', $provider->license(), $provider->isDemo());
            }

            $actual = min($provider->actualCredits(count($rows)), (int) $search->estimated_credits);
            $reservation = $credits->findReservation('search', $search->id);
            $charged = $reservation ? $credits->commit($reservation, $actual, "Pesquisa #{$search->id}") : 0;
            $credits->recordUsage('search', $provider->key(), count($rows), $charged, 0, ['search_id' => $search->id]);

            $search->update([
                'status' => 'succeeded',
                'results_count' => count($rows),
                'charged_credits' => $charged,
                'finished_at' => now(),
            ]);
            $audit->record('search.completed', $search, ['results' => count($rows), 'credits' => $charged]);

            // Opcional (opt-in): diagnostica as empresas com site e recalcula o score ao fim de cada diagnostico.
            app(AutoAuditService::class)->run($search->fresh(), $this->workspaceId);
        });
    }

    public function failed(Throwable $e): void
    {
        $workspace = Workspace::query()->find($this->workspaceId);
        if (! $workspace) {
            return;
        }
        app(CurrentWorkspace::class)->run($workspace, function () use ($e) {
            $credits = app(CreditService::class);
            Search::query()->whereKey($this->searchId)->update([
                'status' => 'failed',
                'error' => mb_substr($e->getMessage(), 0, 500),
                'finished_at' => now(),
            ]);
            if ($reservation = $credits->findReservation('search', $this->searchId)) {
                $credits->release($reservation);
            }
        });
    }
}
