<?php

namespace App\Services;

use App\Models\Company;
use App\Models\OpportunityScore;
use App\Models\SiteAudit;
use Illuminate\Support\Collection;

/** Orquestra score + recomendacoes para uma empresa. */
final class IntelligenceService
{
    public function __construct(
        private readonly OpportunityScorer $scorer,
        private readonly RecommendationEngine $recommendations,
    ) {
    }

    public function latestSucceededAudit(Company $company): ?SiteAudit
    {
        return SiteAudit::query()->with('findings')
            ->where('company_id', $company->id)->where('status', 'succeeded')
            ->latest('id')->first();
    }

    /** @return array{score:OpportunityScore,recommendations:Collection} */
    public function refresh(Company $company, ?SiteAudit $audit = null): array
    {
        $audit ??= $this->latestSucceededAudit($company);
        $audit?->loadMissing('findings');

        return [
            'score' => $this->scorer->score($company, $audit),
            'recommendations' => $this->recommendations->generate($company, $audit),
        ];
    }
}
