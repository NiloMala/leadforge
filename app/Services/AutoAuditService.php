<?php

namespace App\Services;

use App\Exceptions\InsufficientCredits;
use App\Jobs\RunSiteAuditJob;
use App\Models\Company;
use App\Models\Search;
use App\Models\SearchResult;
use App\Models\SiteAudit;
use Illuminate\Support\Facades\DB;

/**
 * Diagnostico automatico opcional apos uma pesquisa (filters.auto_audit). Diagnostica so empresas COM site,
 * ate o teto configurado, reservando 1 credito por diagnostico; sem saldo, para sem derrubar a pesquisa.
 * O score de cada empresa e recalculado quando o diagnostico termina (RunSiteAuditJob).
 */
final class AutoAuditService
{
    public function __construct(
        private readonly CreditService $credits,
        private readonly ProviderRegistry $providers,
        private readonly AuditLogger $audit,
    ) {
    }

    /** @return array{queued:int,skipped_no_credits:int} */
    public function run(Search $search, int $workspaceId): array
    {
        $result = ['queued' => 0, 'skipped_no_credits' => 0];
        if (empty($search->filters['auto_audit'])) {
            return $result;
        }

        $ids = SearchResult::query()->where('search_id', $search->id)
            ->whereIn('outcome', ['created', 'merged'])->whereNotNull('company_id')->pluck('company_id')->unique();
        $companies = Company::query()->whereIn('id', $ids)
            ->whereNotNull('website')->where('website', '!=', '')->where('do_not_contact', false)
            ->orderBy('id')->get();

        $cost = (int) config('leadforge.costs.audit_credits');
        $max = (int) config('leadforge.search.auto_audit_max', 25);

        foreach ($companies as $company) {
            if ($result['queued'] >= $max) {
                break;
            }
            $recent = SiteAudit::query()->where('company_id', $company->id)
                ->where(fn ($q) => $q->whereIn('status', ['queued', 'running'])
                    ->orWhere(fn ($w) => $w->where('status', 'succeeded')->where('created_at', '>=', now()->subDays(30))))
                ->exists();
            if ($recent) {
                continue;
            }

            try {
                $siteAudit = DB::transaction(function () use ($company, $search, $cost) {
                    $siteAudit = SiteAudit::create([
                        'company_id' => $company->id,
                        'requested_by' => $search->user_id,
                        'provider' => $this->providers->diagnostic()->key(),
                        'status' => 'queued',
                    ]);
                    $this->credits->reserve($cost, 'audit', $siteAudit->id);

                    return $siteAudit;
                });
            } catch (InsufficientCredits) {
                $result['skipped_no_credits'] = $companies->count() - $result['queued'];
                break;
            }

            RunSiteAuditJob::dispatch($workspaceId, $siteAudit->id);
            $result['queued']++;
        }

        $this->audit->record('search.auto_audit', $search, $result);

        return $result;
    }
}
