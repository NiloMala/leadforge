<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\Company;
use App\Models\Opportunity;
use App\Models\ProspectIntake;
use App\Models\Showcase;
use App\Support\Permissions;
use App\Support\Segments;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Funil de prospeccao: de quantas empresas foram cadastradas ate quantas fecharam, por segmento, campanha ou origem.
 * Mostra onde o retorno se perde (contatou, respondeu, abriu, assistiu o video, clicou, ganhou).
 */
class FunnelController extends ApiController
{
    private const STEPS = [
        ['key' => 'total', 'label' => 'Cadastradas'],
        ['key' => 'contacted', 'label' => 'Contatadas'],
        ['key' => 'replied', 'label' => 'Responderam'],
        ['key' => 'opened', 'label' => 'Abriram a apresentação'],
        ['key' => 'watched', 'label' => 'Assistiram ao vídeo'],
        ['key' => 'clicked', 'label' => 'Clicaram para falar'],
        ['key' => 'won', 'label' => 'Fecharam'],
    ];

    public function index(Request $request): JsonResponse
    {
        $this->authorizeAbility(Permissions::COMPANIES_VIEW);
        $data = $request->validate([
            'group' => ['nullable', Rule::in(['segment', 'campaign', 'source'])],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
        ]);
        $group = $data['group'] ?? 'segment';

        $companies = Company::query()
            ->when($data['from'] ?? null, fn ($q, $v) => $q->where('created_at', '>=', $v))
            ->when($data['to'] ?? null, fn ($q, $v) => $q->where('created_at', '<=', $v.' 23:59:59'))
            ->get(['id', 'segment', 'source', 'contacted_at', 'replied_at']);

        $campaigns = $group === 'campaign'
            ? ProspectIntake::query()->whereIn('company_id', $companies->pluck('id'))->get(['company_id', 'campaign'])->groupBy('company_id')->map(fn ($g) => $g->first()->campaign)
            : collect();
        $showcases = Showcase::query()->whereIn('company_id', $companies->pluck('id'))->get()->groupBy('company_id');
        $won = Opportunity::query()->where('status', 'won')->whereIn('company_id', $companies->pluck('id'))->pluck('company_id')->flip();

        $rows = [];
        foreach ($companies as $c) {
            $key = match ($group) {
                'campaign' => $campaigns[$c->id] ?? 'sem campanha',
                'source' => $c->source ?: 'sem origem',
                default => $c->segment ?: 'sem segmento',
            };
            $rows[$key] ??= array_fill_keys(array_column(self::STEPS, 'key'), 0);
            $s = $showcases[$c->id] ?? collect();
            $rows[$key]['total']++;
            $rows[$key]['contacted'] += $c->contacted_at ? 1 : 0;
            $rows[$key]['replied'] += $c->replied_at ? 1 : 0;
            $rows[$key]['opened'] += $s->contains(fn ($x) => $x->views_count > 0) ? 1 : 0;
            $rows[$key]['watched'] += $s->contains(fn ($x) => $x->video_seconds > 0) ? 1 : 0;
            $rows[$key]['clicked'] += $s->contains(fn ($x) => $x->cta_clicks > 0) ? 1 : 0;
            $rows[$key]['won'] += isset($won[$c->id]) ? 1 : 0;
        }

        $groups = collect($rows)->map(fn ($counts, $key) => [
            'key' => $key,
            'label' => $group === 'segment' && isset(Segments::LABELS[$key]) ? Segments::LABELS[$key] : $key,
            'counts' => $counts,
            'rates' => $this->rates($counts),
        ])->sortByDesc(fn ($g) => $g['counts']['total'])->values();

        $totals = array_fill_keys(array_column(self::STEPS, 'key'), 0);
        foreach ($rows as $counts) {
            foreach ($counts as $k => $v) {
                $totals[$k] += $v;
            }
        }

        return response()->json(['group' => $group, 'steps' => self::STEPS, 'totals' => ['counts' => $totals, 'rates' => $this->rates($totals)], 'groups' => $groups]);
    }

    /** Taxa de cada etapa sobre a anterior relevante (contato/resposta) e sobre o total. @param array<string,int> $c */
    private function rates(array $c): array
    {
        $pct = fn (int $a, int $b) => $b > 0 ? round($a / $b * 100, 1) : null;

        return [
            'contacted_of_total' => $pct($c['contacted'], $c['total']),
            'replied_of_contacted' => $pct($c['replied'], $c['contacted']),
            'opened_of_contacted' => $pct($c['opened'], $c['contacted']),
            'won_of_contacted' => $pct($c['won'], $c['contacted']),
        ];
    }
}
