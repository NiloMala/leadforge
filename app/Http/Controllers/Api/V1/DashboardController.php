<?php

namespace App\Http\Controllers\Api\V1;

use App\Services\DashboardMetrics;
use App\Support\Permissions;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DashboardController extends ApiController
{
    public function show(Request $request, DashboardMetrics $metrics): JsonResponse
    {
        $this->authorizeAbility(Permissions::DASHBOARD_VIEW);
        [$from, $to] = $this->period($request);

        return response()->json($metrics->build($from, $to));
    }

    /** @return array{0:Carbon,1:Carbon} */
    public static function periodFrom(Request $request): array
    {
        $data = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);
        $from = isset($data['from']) ? Carbon::parse($data['from'])->startOfDay() : now()->subDays(30)->startOfDay();
        $to = isset($data['to']) ? Carbon::parse($data['to'])->endOfDay() : now()->endOfDay();

        return [$from, $to];
    }

    /** @return array{0:Carbon,1:Carbon} */
    private function period(Request $request): array
    {
        return self::periodFrom($request);
    }
}
