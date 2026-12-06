<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\AuditLog;
use App\Support\Permissions;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class AuditLogController extends ApiController
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorizeAbility(Permissions::AUDIT_VIEW);

        // AuditLog nao usa o escopo global (tambem guarda eventos sem workspace): filtro explicito.
        $query = AuditLog::query()->with('user:id,name')
            ->where('workspace_id', $this->workspaceId())
            ->latest('id')
            ->when($request->query('action'), fn ($q, $v) => $q->where('action', $v))
            ->when($request->query('user_id'), fn ($q, $v) => $q->where('user_id', $v));

        return $this->page($query->paginate($this->perPage($request)));
    }
}
