<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\Company;
use App\Models\OpportunityScore;
use App\Services\AuditLogger;
use App\Services\CompanyIngestor;
use App\Services\LeadBlocklist;
use App\Services\CsvCompanyImporter;
use App\Support\Normalize;
use App\Support\Permissions;
use App\Support\Segments;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

class CompanyController extends ApiController
{
    private const STATUSES = ['new', 'qualified', 'disqualified'];

    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorizeAbility(Permissions::COMPANIES_VIEW);

        $query = Company::query()->with('latestScore')->latest('id')
            ->when($request->query('q'), fn ($q, $term) => $q->where('name', 'like', '%'.$term.'%'))
            ->when($request->query('city'), fn ($q, $v) => $q->where('city', $v))
            ->when($request->query('state'), fn ($q, $v) => $q->where('state', strtoupper($v)))
            ->when($request->query('segment'), fn ($q, $v) => $q->where('segment', $v))
            ->when($request->query('status'), fn ($q, $v) => $q->where('status', $v))
            ->when($request->query('source'), fn ($q, $v) => $q->where('source', $v))
            ->when($request->has('is_demo'), fn ($q) => $q->where('is_demo', $request->boolean('is_demo')))
            ->when($request->has('has_website'), fn ($q) => $request->boolean('has_website')
                ? $q->whereNotNull('website') : $q->whereNull('website'))
            // Identidade digital (dado informado por agentes): filtros combinaveis, ex.: sem site + Instagram ativo + nota >= 4,5.
            ->when($request->query('min_rating'), fn ($q, $v) => $q->where('rating', '>=', (float) $v))
            ->when($request->query('min_reviews'), fn ($q, $v) => $q->where('review_count', '>=', (int) $v))
            ->when($request->query('min_followers'), fn ($q, $v) => $q->where('instagram_followers', '>=', (int) $v))
            ->when($request->has('instagram_active') && $request->boolean('instagram_active'), fn ($q) => $q->where('instagram_last_post_on', '>=', now()->subDays(30)->toDateString()))
            // online_booking: 1 = tem, 0 = confirmado que nao tem, unknown = ainda nao verificado.
            ->when($request->query('online_booking') === 'unknown', fn ($q) => $q->whereNull('online_booking'))
            ->when($request->has('online_booking') && $request->query('online_booking') !== 'unknown', fn ($q) => $request->boolean('online_booking') ? $q->where('online_booking', true) : $q->where('online_booking', false))
            // has_instagram: 1 = tem perfil informado, 0 = sem perfil.
            ->when($request->has('has_instagram'), fn ($q) => $request->boolean('has_instagram') ? $q->whereNotNull('instagram')->where('instagram', '!=', '') : $q->where(fn ($w) => $w->whereNull('instagram')->orWhere('instagram', '')))
            ->when($request->query('site_type'), fn ($q, $v) => $q->where('site_type', $v))
            ->when($request->query('site_quality'), fn ($q, $v) => $q->where('site_quality', $v))
            ->when($request->query('campaign'), fn ($q, $v) => $q->whereIn('id', \App\Models\ProspectIntake::query()->select('company_id')->where('campaign', $v)))
            // Somente celulares (11 digitos com 9 apos o DDD): os que provavelmente tem WhatsApp.
            ->when($request->has('whatsapp') && $request->boolean('whatsapp'), fn ($q) => $q->whereRaw('length(phone) = 11 and substr(phone, 3, 1) = ?', ['9']))
            ->when($request->query('min_score') || ($request->has('complete') && $request->boolean('complete')), function ($q) use ($request) {
                $latest = OpportunityScore::query()->selectRaw('max(id)')->groupBy('company_id');
                $q->whereIn('id', OpportunityScore::query()->select('company_id')
                    ->whereIn('id', $latest)
                    ->when($request->query('min_score'), fn ($w, $min) => $w->where('score', '>=', (int) $min))
                    // complete=1: so score com cobertura suficiente (exclui "parcial"), para nao priorizar nota enganosa.
                    ->when($request->has('complete') && $request->boolean('complete'), fn ($w) => $w->where('incomplete', false)));
            })
            // sort=score: melhores oportunidades primeiro; score completo antes de parcial, depois nota.
            ->when($request->query('sort') === 'score', function ($q) {
                $latest = fn (string $column) => OpportunityScore::query()->select($column)->whereColumn('company_id', 'companies.id')->orderByDesc('id')->limit(1);
                $q->reorder()->orderBy($latest('incomplete'))->orderByDesc($latest('score'))->orderByDesc('id');
            });

        return $this->page($query->paginate($this->perPage($request)));
    }

    public function show(int $company): JsonResponse
    {
        $this->authorizeAbility(Permissions::COMPANIES_VIEW);

        return response()->json(Company::query()->with(['sources', 'latestScore', 'intakes'])->findOrFail($company));
    }

    public function store(Request $request, CompanyIngestor $ingestor, AuditLogger $audit, LeadBlocklist $blocklist): JsonResponse
    {
        $this->authorizeAbility(Permissions::COMPANIES_MANAGE);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:190'],
            'category' => ['nullable', 'string', 'max:120'],
            'segment' => ['nullable', Rule::in(Segments::keys())],
            'website' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:190'],
            'address' => ['nullable', 'string', 'max:255'],
            'neighborhood' => ['nullable', 'string', 'max:120'],
            'city' => ['nullable', 'string', 'max:120'],
            'state' => ['nullable', 'string', 'size:2'],
            'cnpj' => ['nullable', 'string', 'max:20'],
        ]);

        if ($existing = $ingestor->findDuplicate($data, 'manual')) {
            return response()->json([
                'message' => 'Ja existe uma empresa correspondente.',
                'code' => 'duplicate_company',
                'company_id' => $existing->id,
            ], 409);
        }

        $result = $ingestor->ingest($data, 'manual', 'declared', ['name' => 'Cadastro manual', 'storable' => true, 'ttl_days' => null]);
        $blocklist->release($data);
        $audit->record('company.created', $result['company']);

        return response()->json($result['company'], 201);
    }

    /** Marca que o primeiro contato foi feito (WhatsApp, Instagram...) e agenda os follow-ups. */
    public function contacted(Request $request, int $company, \App\Services\OutreachService $outreach): JsonResponse
    {
        $this->authorizeAbility(Permissions::COMPANIES_MANAGE);
        $data = $request->validate(['channel' => ['nullable', Rule::in(['whatsapp', 'instagram', 'telefone', 'email'])]]);

        return response()->json($outreach->markContacted(Company::query()->findOrFail($company), $data['channel'] ?? 'whatsapp'));
    }

    /** O lead respondeu: para a cadencia e leva a oportunidade para negociacao. */
    public function replied(int $company, \App\Services\OutreachService $outreach): JsonResponse
    {
        $this->authorizeAbility(Permissions::COMPANIES_MANAGE);

        return response()->json($outreach->markReplied(Company::query()->findOrFail($company)));
    }

    /**
     * Exclui um lead (ex.: nao qualificou). Apaga junto o que depende dele (oportunidades, propostas, diagnosticos,
     * recomendacoes, apresentacoes e o que o agente informou). Bloqueia quando ha historico que nao pode sumir.
     * Por padrao o lead entra na lista de bloqueio e nao volta sozinho; `block=false` permite que volte.
     */
    public function destroy(Request $request, int $company, AuditLogger $audit, LeadBlocklist $blocklist): JsonResponse
    {
        $this->authorizeAbility(Permissions::COMPANIES_MANAGE);
        $request->validate(['block' => ['sometimes', 'boolean']]);
        $block = $request->boolean('block', true);
        $model = Company::query()->findOrFail($company);

        $blocker = match (true) {
            (bool) $model->do_not_contact => 'Este lead pediu para não ser contatado. Mantenha o cadastro para que ele não seja abordado de novo.',
            \App\Models\Order::query()->where('company_id', $model->id)->exists() => 'Este lead já tem pedido. Pedidos e pagamentos não podem ser apagados; marque o lead como desqualificado.',
            \App\Models\Proposal::query()->where('company_id', $model->id)->where('status', 'accepted')->exists() => 'Este lead tem proposta aceita. Marque o lead como desqualificado em vez de excluir.',
            \App\Models\Site::query()->where('company_id', $model->id)->where('status', 'published')->exists() => 'Este lead tem um site publicado. Despublique ou remova o site antes de excluir.',
            default => null,
        };
        abort_if($blocker !== null, 409, $blocker);

        $summary = ['name' => $model->name, 'city' => $model->city, 'phone' => $model->phone, 'source' => $model->source, 'blocked' => $block];
        DB::transaction(function () use ($model, $audit, $summary, $block, $blocklist) {
            if ($block) {
                $blocklist->add($model);
            }
            $audit->record('company.deleted', $model, $summary);
            $model->delete();
        });

        return response()->json(null, 204);
    }

    public function update(Request $request, int $company, AuditLogger $audit): JsonResponse
    {
        $this->authorizeAbility(Permissions::COMPANIES_MANAGE);
        $model = Company::query()->findOrFail($company);
        $data = $request->validate([
            'status' => ['sometimes', Rule::in(self::STATUSES)],
            'segment' => ['sometimes', 'nullable', Rule::in(Segments::keys())],
            'category' => ['sometimes', 'nullable', 'string', 'max:120'],
            'website' => ['sometimes', 'nullable', 'string', 'max:255'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:30'],
            'email' => ['sometimes', 'nullable', 'email', 'max:190'],
        ]);

        if (array_key_exists('segment', $data)) {
            $data['segment_inferred'] = false; // quem edita assume o segmento: deixa de ser inferencia
        }
        if (array_key_exists('website', $data)) {
            $data['domain'] = Normalize::domain($data['website']);
        }
        if (array_key_exists('phone', $data)) {
            $data['phone'] = Normalize::phone($data['phone']);
        }

        $model->fill($data)->save();
        $audit->record('company.updated', $model, ['fields' => array_keys($data)]);
        if (array_intersect(array_keys($data), ['segment', 'website', 'phone', 'email'])) {
            app(CompanyIngestor::class)->autoScore($model); // dados de aderencia/contato mudaram
        }

        return response()->json($model->fresh(['sources', 'latestScore']));
    }

    public function import(Request $request, CsvCompanyImporter $importer): JsonResponse
    {
        $this->authorizeAbility(Permissions::COMPANIES_MANAGE);
        $request->validate([
            'file' => ['required', 'file', 'mimes:csv,txt', 'max:'.(int) config('leadforge.import.max_kb')],
        ]);

        return response()->json($importer->import($request->file('file'), $request->user()->id), 201);
    }
}
