<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\Task;
use App\Services\AuditLogger;
use App\Support\Permissions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

class TaskController extends ApiController
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorizeAbility(Permissions::CRM_VIEW);

        $query = Task::query()->with(['assignee', 'opportunity', 'company'])
            ->when($request->query('kind'), fn ($q, $v) => $q->where('kind', $v))
            ->orderByRaw('due_at is null')->orderBy('due_at')->orderBy('id')
            ->when($request->query('assigned_to'), fn ($q, $v) => $q->where('assigned_to', $v))
            ->when($request->query('opportunity_id'), fn ($q, $v) => $q->where('opportunity_id', $v))
            ->when($request->has('completed'), fn ($q) => $request->boolean('completed')
                ? $q->whereNotNull('completed_at') : $q->whereNull('completed_at'))
            ->when($request->boolean('overdue'), fn ($q) => $q->whereNull('completed_at')->where('due_at', '<', now()));

        return $this->page($query->paginate($this->perPage($request)));
    }

    public function store(Request $request, AuditLogger $audit): JsonResponse
    {
        $this->authorizeAbility(Permissions::CRM_MANAGE);
        $ws = $this->workspaceId();
        $data = $request->validate([
            'title' => ['required', 'string', 'max:190'],
            'due_at' => ['nullable', 'date'],
            'assigned_to' => ['nullable', 'integer', Rule::exists('memberships', 'user_id')->where('workspace_id', $ws)],
            'opportunity_id' => ['nullable', 'integer', Rule::exists('opportunities', 'id')->where('workspace_id', $ws)],
            'company_id' => ['nullable', 'integer', Rule::exists('companies', 'id')->where('workspace_id', $ws)],
        ]);
        $data['assigned_to'] ??= $request->user()->id;

        $task = Task::create($data);
        $audit->record('task.created', $task);

        return response()->json($task->load(['assignee', 'opportunity']), 201);
    }

    public function update(Request $request, int $task, AuditLogger $audit): JsonResponse
    {
        $this->authorizeAbility(Permissions::CRM_MANAGE);
        $model = Task::query()->findOrFail($task);
        $data = $request->validate([
            'title' => ['sometimes', 'string', 'max:190'],
            'due_at' => ['sometimes', 'nullable', 'date'],
            'completed' => ['sometimes', 'boolean'],
        ]);

        if (array_key_exists('completed', $data)) {
            $model->completed_at = $data['completed'] ? ($model->completed_at ?? now()) : null;
            unset($data['completed']);
        }
        $model->fill($data)->save();
        $audit->record('task.updated', $model);

        return response()->json($model->fresh(['assignee', 'opportunity']));
    }
}
