<?php

namespace App\Services;

use App\Models\Company;
use App\Models\OpportunityScore;
use App\Models\Product;
use App\Models\SiteAudit;

/**
 * Pontuacao 0-100 (PRD secao 7). Normaliza apenas as dimensoes OBSERVADAS e informa a cobertura
 * separadamente. Cobertura < limite => "incomplete". Nao e probabilidade calibrada de venda.
 */
final class OpportunityScorer
{
    private const SEVERITY_POINTS = ['high' => 40, 'medium' => 25, 'low' => 10];

    private const CONFIDENCE_FACTOR = ['high' => 1.0, 'medium' => 0.8, 'low' => 0.5];

    public function score(Company $company, ?SiteAudit $audit = null): OpportunityScore
    {
        $weights = config('leadforge.score.weights');
        $matching = $this->matchingProducts($company);

        $dimensions = [
            'digital_gap' => $this->digitalGap($audit),
            'catalog_fit' => $company->segment ? ($matching->isNotEmpty() ? 100 : 0) : null,
            'demand' => $this->demand($company),
            'contactability' => $this->contactability($company),
            'commercial_value' => $matching->isNotEmpty()
                ? (int) min(100, round($matching->max(fn (Product $p) => $p->referenceValueCents()) / config('leadforge.score.value_reference_cents') * 100))
                : null,
        ];

        $observedWeight = 0;
        $weighted = 0.0;
        $detail = [];
        foreach ($weights as $key => $weight) {
            $value = $dimensions[$key] ?? null;
            $detail[$key] = ['value' => $value, 'weight' => $weight, 'observed' => $value !== null];
            if ($value !== null) {
                $observedWeight += $weight;
                $weighted += $weight * $value;
            }
        }

        $totalWeight = array_sum($weights);
        $score = $observedWeight > 0 ? (int) round($weighted / $observedWeight) : 0;
        $coverage = $totalWeight > 0 ? (int) round($observedWeight / $totalWeight * 100) : 0;
        $bands = config('leadforge.score.bands');

        return OpportunityScore::create([
            'company_id' => $company->id,
            'site_audit_id' => $audit?->id,
            'score' => $score,
            'coverage' => $coverage,
            'band' => $score >= $bands['high'] ? 'high' : ($score >= $bands['medium'] ? 'medium' : 'low'),
            'incomplete' => $coverage < config('leadforge.score.incomplete_below_coverage'),
            'dimensions' => $detail,
            'score_version' => config('leadforge.score.version'),
        ]);
    }

    /** @return \Illuminate\Support\Collection<int,Product> */
    public function matchingProducts(Company $company)
    {
        if (! $company->segment) {
            return collect();
        }

        return Product::query()->with('prices')->where('available', true)->get()
            ->filter(fn (Product $p) => in_array($company->segment, $p->segments ?? [], true))
            ->values();
    }

    private function digitalGap(?SiteAudit $audit): ?int
    {
        if (! $audit || $audit->status !== 'succeeded') {
            return null;
        }
        $points = 0.0;
        foreach ($audit->findings as $finding) {
            $points += (self::SEVERITY_POINTS[$finding->severity] ?? 0) * (self::CONFIDENCE_FACTOR[$finding->confidence] ?? 0.5);
        }

        return (int) min(100, round($points));
    }

    private function demand(Company $company): ?int
    {
        if ($company->rating === null || $company->review_count === null) {
            return null;
        }

        return (int) round(min(100, $company->review_count / 2) * ($company->rating / 5));
    }

    private function contactability(Company $company): int
    {
        return match (true) {
            filled($company->email) => 100,
            filled($company->phone) => 70,
            filled($company->website) => 40,
            default => 0,
        };
    }
}
