<?php

namespace App\Http\Controllers\Api\V1;

use App\Jobs\RunSearchJob;
use App\Models\Search;
use App\Models\SearchResult;
use App\Services\AuditLogger;
use App\Services\CompanyIngestor;
use App\Services\CreditService;
use App\Services\ProviderRegistry;
use App\Support\Permissions;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use LogicException;

class SearchController extends ApiController
{
    public function __construct(private readonly ProviderRegistry $providers)
    {
    }

    public function estimate(Request $request, CreditService $credits): JsonResponse
    {
        $this->authorizeAbility(Permissions::SEARCHES_RUN);
        [$provider, $filters, $limit] = $this->parse($request);

        $autoAudit = ! empty($filters['auto_audit']);

        return response()->json([
            'estimated_credits' => $provider->estimateCredits($filters, $limit),
            // Diagnostico automatico (opcional) e cobrado a parte, 1 credito por empresa com site, ate este teto.
            'auto_audit_max_credits' => $autoAudit ? min($limit, (int) config('leadforge.search.auto_audit_max')) * (int) config('leadforge.costs.audit_credits') : 0,
            'available_credits' => $credits->available(),
            'provider' => ['key' => $provider->key(), 'label' => $provider->label(), 'is_demo' => $provider->isDemo()],
        ]);
    }

    public function store(Request $request, CreditService $credits, AuditLogger $audit): JsonResponse
    {
        $this->authorizeAbility(Permissions::SEARCHES_RUN);
        [$provider, $filters, $limit] = $this->parse($request);
        $request->validate(['budget_credits' => ['nullable', 'integer', 'min:1']]);

        $key = $this->idempotencyKey($request);
        if ($key && ($existing = Search::query()->where('idempotency_key', $key)->first())) {
            return response()->json($existing, 200);
        }

        $estimate = $provider->estimateCredits($filters, $limit);
        $budget = $request->input('budget_credits');
        if ($budget !== null && $estimate > (int) $budget) {
            throw ValidationException::withMessages([
                'budget_credits' => "A estimativa ($estimate creditos) excede o orcamento informado ($budget).",
            ]);
        }

        try {
            $search = DB::transaction(function () use ($request, $provider, $filters, $limit, $estimate, $budget, $key, $credits) {
                $search = Search::create([
                    'user_id' => $request->user()->id,
                    'kind' => 'search',
                    'provider' => $provider->key(),
                    'filters' => $filters,
                    'result_limit' => $limit,
                    'estimated_credits' => $estimate,
                    'budget_credits' => $budget,
                    'status' => 'queued',
                    'idempotency_key' => $key,
                ]);
                $credits->reserve($estimate, 'search', $search->id);

                return $search;
            });
        } catch (UniqueConstraintViolationException) {
            return response()->json(Search::query()->where('idempotency_key', $key)->firstOrFail(), 200);
        }

        $audit->record('search.created', $search, ['provider' => $provider->key(), 'estimated_credits' => $estimate]);
        RunSearchJob::dispatch($this->workspaceId(), $search->id);

        return response()->json($search->fresh(), 202);
    }

    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorizeAbility(Permissions::COMPANIES_VIEW);

        return $this->page(
            Search::query()->latest('id')
                ->when($request->query('kind'), fn ($q, $v) => $q->where('kind', $v))
                ->when($request->query('status'), fn ($q, $v) => $q->where('status', $v))
                ->paginate($this->perPage($request))
        );
    }

    public function show(int $search): JsonResponse
    {
        $this->authorizeAbility(Permissions::COMPANIES_VIEW);

        $model = Search::query()->findOrFail($search);
        $counts = SearchResult::query()->where('search_id', $model->id)
            ->selectRaw('outcome, count(*) as c')->groupBy('outcome')->pluck('c', 'outcome');

        return response()->json($model->toArray() + ['outcomes' => [
            'created' => (int) ($counts['created'] ?? 0),
            'merged' => (int) ($counts['merged'] ?? 0),
            'review' => (int) ($counts['review'] ?? 0),
            'blocked' => (int) ($counts['blocked'] ?? 0),
        ]]);
    }

    public function results(Request $request, int $search): AnonymousResourceCollection
    {
        $this->authorizeAbility(Permissions::COMPANIES_VIEW);
        $model = Search::query()->findOrFail($search);

        return $this->page(
            SearchResult::query()
                ->with(['company:id,name,city,state,website,segment,is_demo', 'matchCompany:id,name,city,state,website,segment,is_demo'])
                ->where('search_id', $model->id)
                ->when($request->query('outcome'), fn ($q, $v) => $q->where('outcome', $v))
                ->orderBy('id')
                ->paginate($this->perPage($request))
        );
    }

    public function resolve(Request $request, CompanyIngestor $ingestor, AuditLogger $audit, int $search, int $result): JsonResponse
    {
        $this->authorizeAbility(Permissions::COMPANIES_MANAGE);
        $data = $request->validate(['action' => ['required', Rule::in(['merge', 'create'])]]);
        $model = SearchResult::query()->where('search_id', $search)->findOrFail($result);

        try {
            $resolved = $ingestor->resolveReview($model, $data['action']);
        } catch (LogicException $e) {
            throw ValidationException::withMessages(['action' => $e->getMessage()]);
        }
        $audit->record('search_result.resolved', $resolved, ['action' => $data['action']]);

        return response()->json($resolved->load('company:id,name,city,state,website,segment,is_demo'));
    }

    /** @return array{0:\App\Contracts\CompanySearchProvider,1:array<string,mixed>,2:int} */
    private function parse(Request $request): array
    {
        $data = $request->validate([
            'provider' => ['nullable', Rule::in($this->providers->searchKeys())],
            'city' => ['required', 'string', 'max:120'],
            'state' => ['nullable', 'string', 'size:2'],
            'category' => ['nullable', 'string', 'max:60'],
            'keyword' => ['nullable', 'string', 'max:120'],
            'has_website' => ['nullable', 'boolean'],
            'has_whatsapp' => ['nullable', 'boolean'],
            'auto_audit' => ['nullable', 'boolean'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:'.(int) config('leadforge.search.max_results')],
        ]);

        $provider = $this->providers->search($data['provider'] ?? $this->providers->defaultSearchKey());
        $limit = (int) ($data['limit'] ?? config('leadforge.search.default_results'));
        $filters = array_filter(
            collect($data)->only(['city', 'state', 'category', 'keyword', 'has_website', 'has_whatsapp', 'auto_audit'])->all(),
            fn ($v) => $v !== null
        );

        return [$provider, $filters, $limit];
    }
}
