<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\CreditLedgerEntry;
use App\Services\CreditService;
use App\Services\DashboardMetrics;
use App\Support\Permissions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CreditController extends ApiController
{
    public function show(Request $request, CreditService $credits, DashboardMetrics $metrics): JsonResponse
    {
        $this->authorizeAbility(Permissions::CREDITS_VIEW);
        [$from, $to] = DashboardController::periodFrom($request);

        $ledger = CreditLedgerEntry::query()->latest('id')->paginate($this->perPage($request));

        return response()->json([
            'available' => $credits->available(),
            'reserved' => $credits->reserved(),
            'balance' => $credits->balance(),
            'ledger' => JsonResource::collection($ledger)->response()->getData(true),
            'usage' => $metrics->usage($from, $to),
        ]);
    }
}
