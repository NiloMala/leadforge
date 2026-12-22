<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\ApiIntegration;
use App\Models\Company;
use App\Models\Membership;
use App\Models\Opportunity;
use App\Models\ProspectIntake;
use App\Services\AuditLogger;
use App\Services\CompanyIngestor;
use App\Services\LeadBlocklist;
use App\Services\OpportunityService;
use App\Services\QuickProposalService;
use App\Support\DigitalIdentity;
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

    public function batch(Request $request, CompanyIngestor $ingestor, OpportunityService $opportunities, QuickProposalService $quick, AuditLogger $audit, LeadBlocklist $blocklist): JsonResponse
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
        $count = ['criadas' => 0, 'duplicadas' => 0, 'bloqueadas' => 0, 'erros' => 0];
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
                'bairro' => ['nullable', 'string', 'max:120'],
                'cnpj' => ['nullable', 'string', 'max:20'],
                'razao_social' => ['nullable', 'string', 'max:190'],
                'facebook' => ['nullable', 'string', 'max:190'],
                'google_maps_url' => ['nullable', 'string', 'max:500'],
                'especialidades' => ['nullable'],
                'site_qualidade' => ['nullable', 'in:atualizado,defasado,nao_avaliado'],
                'instagram_seguidores' => ['nullable', 'integer', 'min:0'],
                'instagram_ultimo_post' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
                'agendamento_online' => ['nullable', 'boolean'],
                'identidade_digital' => ['nullable', 'string', 'max:3000'],
                'canais' => ['nullable', 'array', 'max:10'],
            ]);
            if ($v->fails()) {
                $failed = $v->failed();
                $field = (string) array_key_first($failed);
                $rule = strtolower((string) array_key_first($failed[$field] ?? []));
                $results[] = $label + ['resultado' => 'erro', 'motivo' => "Campo inválido: {$field} ({$rule})"];
                $count['erros']++;

                continue;
            }

            $phone = Normalize::phone($item['whatsapp'] ?? null) ?: Normalize::phone($item['telefone'] ?? null);
            // Pagina de rede social / link-na-bio NAO e site proprio: nao conta como "tem site".
            [$website, $siteType] = DigitalIdentity::classifySite($item['site'] ?? null);
            $channels = DigitalIdentity::channels($item['canais'] ?? []);
            if ($siteType === 'rede_social') {
                $channels = DigitalIdentity::channels(array_merge($channels, [['tipo' => 'site_declarado', 'url' => $item['site']]]));
            }
            $instagram = DigitalIdentity::instagramHandle($item['instagram'] ?? null) ?? DigitalIdentity::instagramHandle($siteType === 'rede_social' ? ($item['site'] ?? null) : null);
            $landline = Normalize::phoneKind($item['telefone'] ?? null) === 'landline' ? Normalize::phone($item['telefone']) : null;
            $row = [
                'name' => $item['nome'], 'category' => $item['segmento'] ?? null, 'city' => $item['cidade'] ?? null, 'state' => $item['uf'] ?? null,
                'address' => $item['endereco'] ?? null, 'phone' => $phone, 'website' => $website,
                'neighborhood' => $item['bairro'] ?? null, 'cnpj' => $item['cnpj'] ?? null, 'legal_name' => $item['razao_social'] ?? null,
                'rating' => $item['avaliacao'] ?? null, 'review_count' => $item['qtd_avaliacoes'] ?? null,
            ];

            [$existing, $reason] = $this->findExisting($ingestor, $row, $origin);
            if ($existing !== null) {
                // Reenviar uma empresa ja cadastrada completa so os campos que estao vazios; nunca sobrescreve.
                $filled = $this->enrich($existing, $row, $item, $instagram, $landline, $siteType, $channels);
                $results[] = $label + ['resultado' => 'duplicada', 'id' => $existing->id, 'motivo' => $reason, 'campos_preenchidos' => $filled];
                $count['duplicadas']++;
                if ($filled !== []) {
                    $audit->record('prospecting.company_enriched', $existing, ['origin' => $origin, 'campos' => $filled, 'integration_id' => $integrationId]);
                }

                continue;
            }

            // Lead que o usuario excluiu: nao volta pelo agente.
            if ($blocklist->find($row + ['landline' => $landline, 'instagram' => $instagram]) !== null) {
                $results[] = $label + ['resultado' => 'bloqueada', 'motivo' => 'excluida_pelo_usuario'];
                $count['bloqueadas']++;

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

                $company->forceFill([
                    'instagram' => $instagram,
                    'landline' => $landline,
                    'facebook' => $this->nullable($item['facebook'] ?? null),
                    'google_maps_url' => $this->nullable($item['google_maps_url'] ?? null),
                    'instagram_followers' => $item['instagram_seguidores'] ?? null,
                    'instagram_last_post_on' => $item['instagram_ultimo_post'] ?? null,
                    'online_booking' => array_key_exists('agendamento_online', $item) && $item['agendamento_online'] !== null ? (bool) $item['agendamento_online'] : null,
                    'site_type' => $siteType,
                    'site_quality' => $siteType === 'proprio' ? ($item['site_qualidade'] ?? null) : null,
                    'specialties' => DigitalIdentity::specialties($item['especialidades'] ?? null) ?: null,
                    'channels' => $channels ?: null,
                    'digital_identity' => $this->nullable($item['identidade_digital'] ?? null),
                ])->save();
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
    public function lookup(Request $request, LeadBlocklist $blocklist): JsonResponse
    {
        $this->authorizeAbility(Permissions::PROSPECTING_INTAKE);
        $request->validate(['telefone' => ['nullable', 'string', 'max:30'], 'campanha' => ['nullable', 'string', 'max:190']]);
        abort_if(! $request->filled('telefone') && ! $request->filled('campanha'), 422, 'Informe telefone ou campanha.');

        if ($request->filled('telefone')) {
            $phone = Normalize::phone($request->query('telefone'));
            $companies = $phone === null ? collect() : Company::query()->where('phone', $phone)->get();

            return response()->json(['existe' => $companies->isNotEmpty(), 'bloqueada' => $companies->isEmpty() && $blocklist->find(['phone' => $phone]) !== null, 'empresas' => $companies->map(fn (Company $c) => $this->describe($c))->values()]);
        }

        $ids = ProspectIntake::query()->where('campaign', trim((string) $request->query('campanha')))->orderBy('id')->limit(200)->pluck('company_id');
        $companies = Company::query()->whereIn('id', $ids)->get();

        return response()->json(['existe' => $companies->isNotEmpty(), 'empresas' => $companies->map(fn (Company $c) => $this->describe($c))->values()]);
    }

    /**
     * Preenche apenas os campos VAZIOS de uma empresa ja cadastrada com o que o agente enviou.
     *
     * @param  array<string,mixed>  $row
     * @param  array<string,mixed>  $item
     * @param  list<array<string,mixed>>  $channels
     * @return list<string> nomes (do contrato da API) dos campos preenchidos
     */
    private function enrich(Company $company, array $row, array $item, ?string $instagram, ?string $landline, ?string $siteType, array $channels): array
    {
        $blank = fn ($v) => $v === null || $v === '' || $v === [];
        $candidates = [
            'telefone' => ['phone', $row['phone']],
            'site' => ['website', $row['website']],
            'bairro' => ['neighborhood', $row['neighborhood']],
            'cnpj' => ['cnpj', $row['cnpj']],
            'razao_social' => ['legal_name', $row['legal_name']],
            'endereco' => ['address', $row['address']],
            'avaliacao' => ['rating', $row['rating']],
            'qtd_avaliacoes' => ['review_count', $row['review_count']],
            'instagram' => ['instagram', $instagram],
            'telefone_fixo' => ['landline', $landline],
            'facebook' => ['facebook', $this->nullable($item['facebook'] ?? null)],
            'google_maps_url' => ['google_maps_url', $this->nullable($item['google_maps_url'] ?? null)],
            'instagram_seguidores' => ['instagram_followers', $item['instagram_seguidores'] ?? null],
            'instagram_ultimo_post' => ['instagram_last_post_on', $item['instagram_ultimo_post'] ?? null],
            'agendamento_online' => ['online_booking', array_key_exists('agendamento_online', $item) && $item['agendamento_online'] !== null ? (bool) $item['agendamento_online'] : null],
            'site_tipo' => ['site_type', $siteType],
            'site_qualidade' => ['site_quality', $siteType === 'proprio' ? ($item['site_qualidade'] ?? null) : null],
            'especialidades' => ['specialties', DigitalIdentity::specialties($item['especialidades'] ?? null) ?: null],
            'canais' => ['channels', $channels ?: null],
            'identidade_digital' => ['digital_identity', $this->nullable($item['identidade_digital'] ?? null)],
        ];

        $changes = [];
        $filled = [];
        foreach ($candidates as $campo => [$column, $value]) {
            if ($blank($value)) {
                continue;
            }
            $current = $company->getRawOriginal($column);
            if ($column === 'landline') {
                $current = $company->landline; // considera o fixo derivado do telefone principal
            }
            if ($blank($current)) {
                $changes[$column] = $value;
                $filled[] = $campo;
            }
        }
        if ($changes !== []) {
            $company->forceFill($changes)->save();
        }

        return $filled;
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
