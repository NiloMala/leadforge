<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\Opportunity;
use App\Services\OpportunityService;
use App\Support\Permissions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

class OpportunityController extends ApiController
{
    public function __construct(private readonly OpportunityService $service)
    {
    }

    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorizeAbility(Permissions::CRM_VIEW);

        $query = Opportunity::query()
            ->with(['company:id,name,city,state,is_demo', 'stage:id,name,key,kind', 'product:id,name', 'owner'])
            ->latest('id')
            ->when($request->query('status'), fn ($q, $v) => $q->where('status', $v))
            ->when($request->query('stage_id'), fn ($q, $v) => $q->where('stage_id', $v))
            ->when($request->query('owner_id'), fn ($q, $v) => $q->where('owner_id', $v))
            ->when($request->query('company_id'), fn ($q, $v) => $q->where('company_id', $v))
            ->when($request->query('q'), fn ($q, $term) => $q->where('title', 'like', '%'.$term.'%'));

        return $this->page($query->paginate($this->perPage($request)));
    }

    public function show(int $opportunity): JsonResponse
    {
        $this->authorizeAbility(Permissions::CRM_VIEW);

        $model = Opportunity::query()
            ->with(['company:id,name,city,state,is_demo', 'stage:id,name,key,kind', 'product:id,name', 'owner'])
            ->findOrFail($opportunity);

        return response()->json($model->toArray() + [
            'events' => $model->events()->limit(100)->get(),
            'notes' => $model->notes()->with('author')->limit(100)->get(),
            'tasks' => $model->tasks()->with('assignee')->orderBy('due_at')->get(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorizeAbility(Permissions::CRM_MANAGE);
        $data = $request->validate([
            'company_id' => ['required', 'integer', $this->scopedExists('companies')],
            'product_id' => ['nullable', 'integer', $this->scopedExists('products')],
            'owner_id' => ['nullable', 'integer', $this->memberExists()],
            'title' => ['required', 'string', 'max:190'],
            'estimated_value_cents' => ['nullable', 'integer', 'min:0'],
            'probability' => ['nullable', 'integer', 'between:0,100'],
            'expected_close_date' => ['nullable', 'date_format:Y-m-d'],
            'next_action' => ['nullable', 'string', 'max:190'],
            'source' => ['nullable', 'string', 'max:40'],
            'confirm_duplicate' => ['sometimes', 'boolean'],
        ]);

        $opportunity = $this->service->create($data, (bool) ($data['confirm_duplicate'] ?? false));

        return response()->json($opportunity->load(['company:id,name', 'stage:id,name,key,kind', 'product:id,name', 'owner']), 201);
    }

    public function update(Request $request, int $opportunity): JsonResponse
    {
        $this->authorizeAbility(Permissions::CRM_MANAGE);
        $model = Opportunity::query()->findOrFail($opportunity);
        $data = $request->validate([
            'product_id' => ['sometimes', 'nullable', 'integer', $this->scopedExists('products')],
            'owner_id' => ['sometimes', 'nullable', 'integer', $this->memberExists()],
            'title' => ['sometimes', 'string', 'max:190'],
            'estimated_value_cents' => ['sometimes', 'nullable', 'integer', 'min:0'],
            'probability' => ['sometimes', 'nullable', 'integer', 'between:0,100'],
            'expected_close_date' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'next_action' => ['sometimes', 'nullable', 'string', 'max:190'],
            'source' => ['sometimes', 'nullable', 'string', 'max:40'],
        ]);

        $this->service->update($model, $data);

        return response()->json($model->fresh(['company:id,name', 'stage:id,name,key,kind', 'product:id,name', 'owner']));
    }

    public function stage(Request $request, int $opportunity): JsonResponse
    {
        $this->authorizeAbility(Permissions::CRM_MANAGE);
        $model = Opportunity::query()->findOrFail($opportunity);
        $data = $request->validate([
            'stage_id' => ['required', 'integer'],
            'lost_reason' => ['nullable', 'string', 'max:190'],
        ]);

        $this->service->moveStage($model, (int) $data['stage_id'], $data['lost_reason'] ?? null);

        return response()->json($model->fresh(['company:id,name', 'stage:id,name,key,kind', 'product:id,name', 'owner']));
    }

    public function note(Request $request, int $opportunity): JsonResponse
    {
        $this->authorizeAbility(Permissions::CRM_MANAGE);
        $model = Opportunity::query()->findOrFail($opportunity);
        $data = $request->validate(['body' => ['required', 'string', 'max:5000']]);

        return response()->json($this->service->addNote($model, $data['body'])->load('author'), 201);
    }

    private function scopedExists(string $table): \Illuminate\Validation\Rules\Exists
    {
        return Rule::exists($table, 'id')->where('workspace_id', $this->workspaceId());
    }

    private function memberExists(): \Illuminate\Validation\Rules\Exists
    {
        return Rule::exists('memberships', 'user_id')->where('workspace_id', $this->workspaceId());
    }
}
