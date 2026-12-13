<?php

namespace App\Services;

use App\Models\Company;
use App\Models\Product;
use App\Models\Recommendation;
use App\Models\SiteAudit;
use App\Support\Segments;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Recomendacao por regras deterministicas (elegibilidade por segmento/disponibilidade + evidencias
 * do diagnostico). A justificativa e montada a partir de dados reais; nada e inventado e nao ha
 * promessa de resultado. Uma camada de IA pode futuramente reescrever o texto (source="ai"),
 * sempre validada e com consumo registrado em usage_events.
 */
final class RecommendationEngine
{
    private const CONFIDENCE_ORDER = ['high' => 0, 'medium' => 1, 'low' => 2];

    public function __construct(private readonly OpportunityScorer $scorer)
    {
    }

    /** @return Collection<int,Recommendation> */
    public function generate(Company $company, ?SiteAudit $audit = null): Collection
    {
        $eligible = $this->scorer->matchingProducts($company);
        $findings = $audit && $audit->status === 'succeeded' ? $audit->findings : collect();
        $kindsMap = config('leadforge.finding_product_kinds');
        $labels = config('leadforge.finding_labels');

        $drafts = [];
        foreach ($eligible as $product) {
            $supporting = $findings->filter(
                fn ($f) => in_array($product->kind, $kindsMap[$f->type] ?? [], true)
            );

            if ($supporting->isNotEmpty()) {
                $confidence = $supporting->contains(fn ($f) => $f->confidence === 'high') ? 'high' : 'medium';
                $reasons = $supporting->map(fn ($f) => $labels[$f->type] ?? $f->type)->unique()->implode('; ');
                $rationale = "Diagnóstico registrou: {$reasons}. O produto \"{$product->name}\" atende o segmento ".(Segments::LABELS[$company->segment] ?? $company->segment).'.';
                $next = 'Revisar as evidências do diagnóstico e preparar a abordagem.';
            } else {
                $confidence = 'low';
                $rationale = "O produto \"{$product->name}\" atende o segmento ".(Segments::LABELS[$company->segment] ?? $company->segment)
                    .($audit ? ', mas o diagnóstico não registrou lacuna que o justifique.' : '; ainda não há diagnóstico para sustentar a recomendação.');
                $next = $audit ? 'Avaliar manualmente a aderência antes de abordar.' : 'Executar o diagnóstico digital da empresa.';
            }

            if ($product->partner_product_id && ($partner = $product->partner) && $partner['active']) {
                $rationale .= ' Sistema pronto para contratar, com link de indicação e comissão de '.rtrim(rtrim(number_format((float) $partner['commission_percent'], 2, ',', ''), '0'), ',').'%.';
            }

            $drafts[] = [
                'product' => $product,
                'confidence' => $confidence,
                'rationale' => $rationale,
                'evidence_ids' => $supporting->pluck('id')->values()->all(),
                'missing_information' => $audit ? [] : ['diagnostico'],
                'next_action' => $next,
            ];
        }

        // Na mesma confianca, sistemas parceiros (prontos para vender, com comissao) vem primeiro, os especificos do segmento antes dos universais.
        usort($drafts, fn ($a, $b) => [self::CONFIDENCE_ORDER[$a['confidence']], $a['product']->partner_product_id ? 0 : 1, count($a['product']->segments ?? []), $a['product']->referenceValueCents() * -1]
            <=> [self::CONFIDENCE_ORDER[$b['confidence']], $b['product']->partner_product_id ? 0 : 1, count($b['product']->segments ?? []), $b['product']->referenceValueCents() * -1]);

        return DB::transaction(function () use ($company, $drafts) {
            Recommendation::query()->where('company_id', $company->id)->delete();

            return collect($drafts)->map(fn ($d) => Recommendation::create([
                'company_id' => $company->id,
                'product_id' => $d['product']->id,
                'rationale' => $d['rationale'],
                'evidence_ids' => $d['evidence_ids'],
                'confidence' => $d['confidence'],
                'missing_information' => $d['missing_information'],
                'next_action' => $d['next_action'],
                'source' => 'rules',
            ]));
        });
    }
}
