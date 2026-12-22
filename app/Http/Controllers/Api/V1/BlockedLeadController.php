<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\BlockedLead;
use App\Services\AuditLogger;
use App\Support\Permissions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/** Leads excluidos que nao voltam pelo agente, pela pesquisa ou pelo CSV. */
class BlockedLeadController extends ApiController
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorizeAbility(Permissions::COMPANIES_MANAGE);

        return $this->page(BlockedLead::query()->latest('id')->paginate($this->perPage($request)));
    }

    public function destroy(int $blockedLead, AuditLogger $audit): JsonResponse
    {
        $this->authorizeAbility(Permissions::COMPANIES_MANAGE);
        $model = BlockedLead::query()->findOrFail($blockedLead);
        $audit->record('blocked_lead.released', $model, ['name' => $model->name, 'city' => $model->city]);
        $model->delete();

        return response()->json(null, 204);
    }
}
