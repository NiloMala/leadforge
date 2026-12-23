<?php

namespace App\Http\Controllers\Api\V1;

use App\Services\TodayQueue;
use App\Support\Permissions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TodayController extends ApiController
{
    public function index(Request $request, TodayQueue $queue): JsonResponse
    {
        $this->authorizeAbility(Permissions::CRM_VIEW);
        $data = $request->validate(['goal' => ['nullable', 'integer', 'min:1', 'max:50']]);

        return response()->json($queue->build((int) ($data['goal'] ?? 10)));
    }
}
