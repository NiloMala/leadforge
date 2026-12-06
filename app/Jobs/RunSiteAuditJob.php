<?php

namespace App\Jobs;

use App\Models\Company;
use App\Models\SiteAudit;
use App\Models\Workspace;
use App\Services\AuditLogger;
use App\Services\CreditService;
use App\Services\IntelligenceService;
use App\Services\ProviderRegistry;
use App\Tenancy\CurrentWorkspace;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Throwable;

/** Diagnostico digital assincrono: grava achados, debita creditos, recalcula score e recomendacoes. */
class RunSiteAuditJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    public int $timeout = 90;

    public function __construct(public int $workspaceId, public int $auditId)
    {
    }

    public function handle(CurrentWorkspace $current, ProviderRegistry $providers, CreditService $credits, IntelligenceService $intelligence, AuditLogger $audit): void
    {
        $current->run(Workspace::query()->findOrFail($this->workspaceId), function () use ($providers, $credits, $intelligence, $audit) {
            $siteAudit = SiteAudit::query()->find($this->auditId);
            if (! $siteAudit || ! in_array($siteAudit->status, ['queued', 'running'], true)) {
                return;
            }
            $siteAudit->update(['status' => 'running', 'error' => null]);

            $company = Company::query()->findOrFail($siteAudit->company_id);
            $provider = $providers->diagnostic();
            $result = $provider->diagnose($company);

            DB::transaction(function () use ($siteAudit, $result) {
                $siteAudit->findings()->delete();
                foreach ($result['findings'] as $finding) {
                    $siteAudit->findings()->create($finding + ['observed_at' => now()]);
                }
                $siteAudit->update([
                    'status' => 'succeeded',
                    'checked_url' => $result['checked_url'],
                    'http_status' => $result['http_status'],
                    'summary' => $result['summary'],
                    'finished_at' => now(),
                ]);
            });

            $cost = (int) config('leadforge.costs.audit_credits');
            $reservation = $credits->findReservation('audit', $siteAudit->id);
            $charged = $reservation ? $credits->commit($reservation, $cost, "Diagnostico #{$siteAudit->id}") : 0;
            $credits->recordUsage('diagnostic', $provider->key(), 1, $charged, 0, ['audit_id' => $siteAudit->id, 'company_id' => $company->id]);

            $intelligence->refresh($company, $siteAudit->fresh('findings'));
            $audit->record('audit.completed', $siteAudit, ['findings' => count($result['findings']), 'credits' => $charged]);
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
            SiteAudit::query()->whereKey($this->auditId)->update([
                'status' => 'failed',
                'error' => mb_substr($e->getMessage(), 0, 500),
                'finished_at' => now(),
            ]);
            if ($reservation = $credits->findReservation('audit', $this->auditId)) {
                $credits->release($reservation);
            }
        });
    }
}
