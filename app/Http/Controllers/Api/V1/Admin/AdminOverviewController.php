<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\AccessRequest;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

/** Visao global da plataforma (somente superadmin). Apenas contagens e saldos agregados. */
class AdminOverviewController extends Controller
{
    public function show(): JsonResponse
    {
        $since = now()->subDays(30);

        return response()->json([
            'workspaces' => [
                'total' => Workspace::query()->count(),
                'active' => Workspace::query()->where('status', 'active')->count(),
                'suspended' => Workspace::query()->where('status', 'suspended')->count(),
            ],
            'users' => ['total' => User::query()->count()],
            'access_requests' => [
                'new' => AccessRequest::query()->where('status', 'new')->count(),
                'total' => AccessRequest::query()->count(),
            ],
            'credits' => [
                'granted_total' => (int) DB::table('credit_ledger')->where('type', 'grant')->sum('amount'),
                'consumed_total' => abs((int) DB::table('credit_ledger')->where('type', 'debit')->sum('amount')),
                'consumed_30d' => abs((int) DB::table('credit_ledger')->where('type', 'debit')->where('created_at', '>=', $since)->sum('amount')),
                'reserved_now' => (int) DB::table('credit_reservations')->where('status', 'reserved')->sum('amount'),
            ],
            'usage_30d' => [
                'searches' => DB::table('searches')->where('created_at', '>=', $since)->count(),
                'diagnostics' => DB::table('site_audits')->where('created_at', '>=', $since)->count(),
            ],
            'failed_jobs' => DB::table('failed_jobs')->count(),
        ]);
    }
}
