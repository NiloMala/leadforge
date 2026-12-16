<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\ApiIntegration;
use App\Models\Company;
use App\Models\Membership;
use App\Models\Opportunity;
use App\Models\ProspectIntake;
use App\Services\AuditLogger;
use App\Services\CompanyIngestor;
use App\Services\OpportunityService;
use App\Services\QuickProposalService;
use App\Support\Normalize;
use App\Support\Permissions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

/**
 * Entrada de prospeccoes por agente externo (Muse). Cria empresa + oportunidade na primeira etapa do funil;
 * NUNCA atualiza nem mescla empresa existente (duplicada e so reportada). Diagnostico, oportunidade, mensagem e score
 * do agente ficam registrados como informacao do agente, separados do que o sistema observa.
 */
class ProspectingIntakeController extends ApiController
{
    public const MAX_BATCH = 50;

    public function batch(Request $request, CompanyIngestor $ingestor, OpportunityService $opportunities, QuickProposalService $quick, AuditLogger $audit): JsonResponse
    {
        $this->authorizeAbility(Permissions::PROSPECTING_INTAKE);
        $head = $request->validate([
            'origem' => ['nullable', 'string', 'max:40'],
            'campanha' => ['required', 'string', 'max:190'],
            'empresas' => ['required', 'array', 'min:1', 'max:'.self::MAX_BATCH],
        ]);
        $origin = trim((string) ($head['origem'] ?? '')) ?: 'muse';
        $campaign = trim($head['campanha']);
        $integrationId = ApiIntegration::query()->where('user_id', $request->user()->id)->value('id');
        $ownerId = Membership::query()->where('workspace_id', $this->workspaceId())
            ->whereHas('role', fn ($q) => $q->where('key', 'owner'))->orderBy('id')->value('user_id');

        $results = [];
        $count = ['criadas' => 0, 'duplicadas' => 0, 'erros' => 0];
        foreach (array_values($head['empresas']) as $i => $item) {
            $item = is_array($item) ? $item : [];
            $label = ['indice' => $i, 'nome' => is_string($item['nome'] ?? null) ? $item['nome'] : null];

            $v = Validator::make($item, [
                'nome' => ['required', 'string', 'max:190'],
                'segmento' => ['nullable', 'string', 'max:120'],
                'cidade' => ['nullable', 'string', 'max:120'],
                'uf' => ['nullable', 'string', 'size:2'],
                'endereco' => ['nullable', 'string', 'max:255'],
                'telefone' => ['nullable', 'string', 'max:30'],
                'whatsapp' => ['nullable', 'string', 'max:30'],
                'site' => ['nullable', 'string', 'max:255'],
                'instagram' => ['nullable', 'string', 'max:190'],
                'avaliacao' => ['nullable', 'numeric', 'between:0,5'],
                'qtd_avaliacoes' => ['nullable', 'integer', 'min:0'],
                'diagnostico' => ['nullable', 'string', 'max:3000'],
                'oportunidade' => ['nullable', 'string', 'max:3000'],
                'mensagem_sugerida' => ['nullable', 'string', 'max:3000'],
                'score' => ['nullable', 'integer', 'between:0,100'],
            ]);
            if ($v->fails()) {
                $results[] = $label + ['resultado' => 'erro', 'motivo' => $v->errors()->first()];
                $count['erros']++;

                continue;
            }

            $phone = Normalize::phone($item['whatsapp'] ?? null) ?: Normalize::phone($item['telefone'] ?? null);
            $row = [
                'name' => $item['nome'], 'category' => $item['segmento'] ?? null, 'city' => $item['cidade'] ?? null, 'state' => $item['uf'] ?? null,
                'address' => $item['endereco'] ?? null, 'phone' => $phone, 'website' => $item['site'] ?? null,
                'rating' => $item['avaliacao'] ?? null, 'review_count' => $item['qtd_avaliacoes'] ?? null,
            ];

            [$existing, $reason] = $this->findExisting($ingestor, $row, $origin);
            if ($existing !== null) {
                $results[] = $label + ['resultado' => 'duplicada', 'id' => $existing->id, 'motivo' => $reason];
                $count['duplicadas']++;

                continue;
            }

            try {
                $outcome = $ingestor->ingest($row, $origin, 'declared');
                $company = $outcome['company'];
                if ($outcome['outcome'] !== 'created' || $company === null) {
                    $match = $outcome['match'];
                    $results[] = $label + ['resultado' => 'duplicada', 'id' => $match?->id, 'motivo' => 'cadastro_existente'];
                    $count['duplicadas']++;

                    continue;
                }

                $company->forceFill(['instagram' => $this->nullable($item['instagram'] ?? null)])->save();
                ProspectIntake::create([
                    'company_id' => $company->id,
                    'integration_id' => $integrationId,
                    'origin' => $origin,
                    'campaign' => $campaign,
                    'diagnosis' => $this->nullable($item['diagnostico'] ?? null),
                    'opportunity' => $this->nullable($item['oportunidade'] ?? null),
                    'suggested_message' => $this->nullable($item['mensagem_sugerida'] ?? null),
                    'external_score' => $item['score'] ?? null,
                    'whatsapp' => Normalize::phone($item['whatsapp'] ?? null),
                ]);

                $product = $quick->topProduct($company->fresh());
                $value = $product ? (int) $product->priceCents('setup') + 12 * (int) $product->priceCents('recurring') : 0;
                $opportunity = $opportunities->create([
                    'company_id' => $company->id,
                    'product_id' => $product?->id,
                    'owner_id' => $ownerId,
                    'title' => "{$company->name} — {$campaign}",
                    'estimated_value_cents' => $value ?: null,
                    'source' => $origin,
                    'next_action' => 'Abordar',
                ], true);
                $audit->record('prospecting.company_created', $company, ['origin' => $origin, 'campaign' => $campaign, 'integration_id' => $integrationId]);

                $results[] = $label + ['resultado' => 'criada', 'id' => $company->id, 'oportunidade_id' => $opportunity->id];
                $count['criadas']++;
            } catch (\Throwable $e) {
                report($e);
                $results[] = $label + ['resultado' => 'erro', 'motivo' => 'Falha ao gravar esta empresa.'];
                $count['erros']++;
            }
        }
        $audit->record('prospecting.batch', null, ['origin' => $origin, 'campaign' => $campaign, 'integration_id' => $integrationId] + $count);

        return response()->json(['campanha' => $campaign, 'resumo' => $count, 'resultados' => $results]);
    }

    /** Consulta por telefone (qualquer formato) ou por campanha, para o agente nao repetir. */
    public function lookup(Request $request): JsonResponse
    {
        $this->authorizeAbility(Permissions::PROSPECTING_INTAKE);
        $request->validate(['telefone' => ['nullable', 'string', 'max:30'], 'campanha' => ['nullable', 'string', 'max:190']]);
        abort_if(! $request->filled('telefone') && ! $request->filled('campanha'), 422, 'Informe telefone ou campanha.');

        if ($request->filled('telefone')) {
            $phone = Normalize::phone($request->query('telefone'));
            $companies = $phone === null ? collect() : Company::query()->where('phone', $phone)->get();

            return response()->json(['existe' => $companies->isNotEmpty(), 'empresas' => $companies->map(fn (Company $c) => $this->describe($c))->values()]);
        }

        $ids = ProspectIntake::query()->where('campaign', trim((string) $request->query('campanha')))->orderBy('id')->limit(200)->pluck('company_id');
        $companies = Company::query()->whereIn('id', $ids)->get();

        return response()->json(['existe' => $companies->isNotEmpty(), 'empresas' => $companies->map(fn (Company $c) => $this->describe($c))->values()]);
    }

    /** @return array{0:?Company,1:?string} */
    private function findExisting(CompanyIngestor $ingestor, array $row, string $origin): array
    {
        if ($row['phone'] && ($c = Company::query()->where('phone', $row['phone'])->first())) {
            return [$c, 'telefone'];
        }
        if ($row['city']) {
            $name = Normalize::text($row['name']);
            $c = Company::query()->where('city', $row['city'])->get()->first(fn (Company $x) => Normalize::text($x->name) === $name);
            if ($c) {
                return [$c, 'nome_cidade'];
            }
        }
        // Dominio, CNPJ ou nome muito parecido: o cadastro automatico nao arrisca duplicar.
        $c = $ingestor->findDuplicate($row, $origin);

        return $c ? [$c, 'cadastro_semelhante'] : [null, null];
    }

    /** @return array<string,mixed> */
    private function describe(Company $company): array
    {
        $opportunity = Opportunity::query()->with('stage:id,name')->where('company_id', $company->id)->latest('id')->first();

        return [
            'id' => $company->id,
            'nome' => $company->name,
            'cidade' => $company->city,
            'status' => $company->status,
            'nao_contatar' => (bool) $company->do_not_contact,
            'etapa_funil' => $opportunity?->stage?->name,
            'oportunidade_id' => $opportunity?->id,
        ];
    }

    private function nullable(mixed $value): ?string
    {
        $value = is_string($value) ? trim($value) : null;

        return $value === '' ? null : $value;
    }
}
