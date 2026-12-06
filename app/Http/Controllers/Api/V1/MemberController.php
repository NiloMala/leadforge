<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\Membership;
use App\Support\Permissions;
use Illuminate\Http\JsonResponse;

class MemberController extends ApiController
{
    /** Membros do workspace atual (para seletores de responsavel). Somente leitura. */
    public function index(): JsonResponse
    {
        $this->authorizeAbility(Permissions::CRM_VIEW);

        // Membership nao usa o escopo global (e a fonte do acesso): filtro explicito por workspace.
        $members = Membership::query()
            ->with(['user:id,name,email', 'role:id,key,name'])
            ->where('workspace_id', $this->workspaceId())
            ->get()
            ->sortBy(fn (Membership $m) => mb_strtolower($m->user->name))
            ->map(fn (Membership $m) => [
                'id' => $m->user->id,
                'name' => $m->user->name,
                'email' => $m->user->email,
                'role' => ['key' => $m->role->key, 'name' => $m->role->name],
            ])->values();

        return response()->json(['data' => $members]);
    }
}
