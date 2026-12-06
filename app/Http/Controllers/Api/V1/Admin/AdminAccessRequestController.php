<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\AccessRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Validation\Rule;

/** Fila de solicitacoes de acesso vindas da landing page (somente superadmin). */
class AdminAccessRequestController extends Controller
{
    public function index(Request $request)
    {
        $request->validate([
            'status' => ['nullable', Rule::in(AccessRequest::STATUSES)],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        return JsonResource::collection(
            AccessRequest::query()
                ->when($request->filled('status'), fn ($q) => $q->where('status', $request->query('status')))
                ->orderByDesc('id')
                ->paginate(max(1, min((int) $request->query('per_page', 25), 100)))
        );
    }

    public function update(Request $request, int $accessRequest): JsonResponse
    {
        $data = $request->validate([
            'status' => ['required', Rule::in(AccessRequest::STATUSES)],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $item = AccessRequest::query()->findOrFail($accessRequest);
        $item->forceFill([
            'status' => $data['status'],
            'notes' => array_key_exists('notes', $data) ? $data['notes'] : $item->notes,
            'handled_by' => $data['status'] === 'new' ? null : $request->user()->id,
            'handled_at' => $data['status'] === 'new' ? null : now(),
        ])->save();

        return response()->json($item->fresh());
    }
}
