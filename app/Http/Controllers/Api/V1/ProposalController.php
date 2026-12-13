<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\Opportunity;
use App\Models\Proposal;
use App\Sales\ProposalContent;
use App\Models\Company;
use App\Services\ProposalService;
use App\Services\QuickProposalService;
use App\Support\Permissions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Propostas comerciais (PRD secao 12), lado do workspace. O aceite do cliente fica em PublicProposalController. */
class ProposalController extends ApiController
{
    public function __construct(private readonly ProposalService $service)
    {
    }

    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorizeAbility(Permissions::PROPOSALS_VIEW);
        $request->validate(['status' => ['nullable', 'in:'.implode(',', Proposal::STATUSES)]]);

        $query = Proposal::query()
            ->with('company:id,name,city,state,is_demo')
            ->latest('id')
            ->when($request->query('status'), fn ($q, $v) => $q->where('status', $v))
            ->when($request->query('company_id'), fn ($q, $v) => $q->where('company_id', $v))
            ->when($request->query('opportunity_id'), fn ($q, $v) => $q->where('opportunity_id', $v))
            ->when($request->query('q'), fn ($q, $term) => $q->where(fn ($w) => $w->where('title', 'like', '%'.$term.'%')->orWhere('number', 'like', '%'.$term.'%')));

        $page = $query->paginate($this->perPage($request));
        $totals = \App\Models\ProposalVersion::query()
            ->whereIn('proposal_id', $page->pluck('id'))
            ->get(['proposal_id', 'version', 'one_time_cents', 'recurring_cents'])
            ->groupBy('proposal_id');
        $page->getCollection()->transform(function (Proposal $p) use ($totals) {
            $v = ($totals[$p->id] ?? collect())->firstWhere('version', $p->current_version);
            $p->setAttribute('one_time_cents', (int) ($v->one_time_cents ?? 0));
            $p->setAttribute('recurring_cents', (int) ($v->recurring_cents ?? 0));

            return $p;
        });

        return $this->page($page);
    }

    public function show(int $proposal): JsonResponse
    {
        $this->authorizeAbility(Permissions::PROPOSALS_VIEW);

        return response()->json($this->detail($this->find($proposal)));
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorizeAbility(Permissions::PROPOSALS_MANAGE);
        $data = $request->validate([
            'company_id' => ['required', 'integer', $this->scopedExists('companies')],
            'opportunity_id' => ['nullable', 'integer', $this->scopedExists('opportunities')],
            'title' => ['required', 'string', 'max:190'],
            'valid_until' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:today'],
            'content' => ['required', 'array'],
        ] + ProposalContent::rules('content'));
        $this->assertProducts($data['content']);
        $this->assertOpportunityBelongs($data);

        return response()->json($this->detail($this->service->create($data)), 201);
    }

    public function update(Request $request, int $proposal): JsonResponse
    {
        $this->authorizeAbility(Permissions::PROPOSALS_MANAGE);
        $model = $this->find($proposal);
        $data = $request->validate([
            'title' => ['sometimes', 'string', 'max:190'],
            'valid_until' => ['sometimes', 'nullable', 'date_format:Y-m-d', 'after_or_equal:today'],
            'content' => ['sometimes', 'array'],
        ] + $this->optionalContentRules());
        if (isset($data['content'])) {
            $this->assertProducts($data['content']);
        }

        return response()->json($this->detail($this->service->update($model, $data)));
    }

    /** Trava a versao e emite o link publico. O token aparece SOMENTE nesta resposta. */
    public function send(int $proposal): JsonResponse
    {
        $this->authorizeAbility(Permissions::PROPOSALS_MANAGE);
        [$model, $token] = $this->service->send($this->find($proposal));

        return response()->json($this->detail($model) + [
            'token' => $token,
            'public_url' => $this->publicUrl($token),
        ]);
    }

    /** Empresa + produto -> oportunidade, proposta enviada e mensagem de WhatsApp prontas. */
    public function quick(Request $request, int $company, QuickProposalService $quick): JsonResponse
    {
        $this->authorizeAbility(Permissions::PROPOSALS_MANAGE);
        $this->authorizeAbility(Permissions::CRM_MANAGE);
        $data = $request->validate([
            'product_id' => ['nullable', 'integer', $this->scopedExists('products')],
            'send' => ['sometimes', 'boolean'],
        ]);

        return response()->json($quick->run(Company::query()->findOrFail($company), $data['product_id'] ?? null, (bool) ($data['send'] ?? true), $this->publicBase()));
    }

    /** Lote: ate 25 empresas, cada uma com o produto da melhor recomendacao (ou o produto informado). */
    public function quickBatch(Request $request, QuickProposalService $quick): JsonResponse
    {
        $this->authorizeAbility(Permissions::PROPOSALS_MANAGE);
        $this->authorizeAbility(Permissions::CRM_MANAGE);
        $data = $request->validate([
            'company_ids' => ['required', 'array', 'min:1', 'max:25'],
            'company_ids.*' => ['integer', $this->scopedExists('companies')],
            'product_id' => ['nullable', 'integer', $this->scopedExists('products')],
        ]);

        $results = [];
        $skipped = [];
        foreach (Company::query()->whereIn('id', array_unique($data['company_ids']))->get() as $company) {
            try {
                $results[] = $quick->run($company, $data['product_id'] ?? null, true, $this->publicBase());
            } catch (ValidationException $e) {
                $skipped[] = ['company_id' => $company->id, 'name' => $company->name, 'reason' => collect($e->errors())->flatten()->first()];
            }
        }

        return response()->json(['created' => $results, 'skipped' => $skipped]);
    }

    public function revokeLink(int $proposal): JsonResponse
    {
        $this->authorizeAbility(Permissions::PROPOSALS_MANAGE);

        return response()->json($this->detail($this->service->revokeLink($this->find($proposal))));
    }

    public function cancel(int $proposal): JsonResponse
    {
        $this->authorizeAbility(Permissions::PROPOSALS_MANAGE);

        return response()->json($this->detail($this->service->cancel($this->find($proposal))));
    }

    private function find(int $id): Proposal
    {
        return Proposal::query()->findOrFail($id);
    }

    /** @return array<string,mixed> */
    private function detail(Proposal $proposal): array
    {
        $proposal->load(['company:id,name,city,state,email,phone,is_demo', 'versions', 'acceptance', 'order']);

        return $proposal->toArray();
    }

    private function publicBase(): string
    {
        $scheme = config('leadforge.sites.scheme', 'https');
        $host = config('leadforge.sites.app_host');

        return $scheme.'://'.$host.rtrim((string) config('leadforge.proposals.public_path', '/proposta/'), '/');
    }

    private function publicUrl(string $token): string
    {
        return $this->publicBase().'/'.$token;
    }

    /** @return array<string,mixed> mesmas regras do conteudo, mas todas opcionais (PATCH) */
    private function optionalContentRules(): array
    {
        return collect(ProposalContent::rules('content'))
            ->map(fn ($rules) => array_map(fn ($r) => $r === 'required' ? 'sometimes' : $r, $rules))
            ->all();
    }

    /** @param array<string,mixed> $content */
    private function assertProducts(array $content): void
    {
        $ids = collect($content['items'] ?? [])->pluck('product_id')->filter()->unique()->values();
        if ($ids->isEmpty()) {
            return;
        }
        $found = \App\Models\Product::query()->whereIn('id', $ids)->pluck('id');
        if ($found->count() !== $ids->count()) {
            throw ValidationException::withMessages(['content.items' => 'Produto do catalogo nao encontrado.']);
        }
    }

    /** @param array<string,mixed> $data */
    private function assertOpportunityBelongs(array $data): void
    {
        if (empty($data['opportunity_id'])) {
            return;
        }
        $belongs = Opportunity::query()->where('id', $data['opportunity_id'])->where('company_id', $data['company_id'])->exists();
        if (! $belongs) {
            throw ValidationException::withMessages(['opportunity_id' => 'A oportunidade nao pertence a esta empresa.']);
        }
    }

    private function scopedExists(string $table): \Illuminate\Validation\Rules\Exists
    {
        return Rule::exists($table, 'id')->where('workspace_id', $this->workspaceId());
    }
}
