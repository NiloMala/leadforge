<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\Order;
use App\Models\Proposal;
use App\Support\Permissions;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Relatorios comerciais (PRD secao 22). Tudo vem de registros observados; MRR conta so pedidos pagos e
 * ativos e fica separado da receita pontual. Receita de contratos vendidos aos clientes finais, que NAO
 * se mistura com a assinatura da plataforma.
 */
class ReportController extends ApiController
{
    public function revenue(Request $request): JsonResponse
    {
        $this->authorizeAbility(Permissions::REPORTS_VIEW);
        [$from, $to] = $this->period($request);

        $live = fn () => Order::query()->where('payment_status', 'paid')->whereIn('status', ['onboarding', 'completed']);
        $byStatus = Order::query()->selectRaw('status, count(*) as c')->groupBy('status')->pluck('c', 'status');

        return response()->json([
            'period' => ['from' => $from->toDateString(), 'to' => $to->toDateString()],
            'source' => 'customer_contracts',
            'mrr_cents' => (int) $live()->sum('recurring_cents'),
            'active_recurring_orders' => $live()->where('recurring_cents', '>', 0)->count(),
            'one_time_paid_in_period_cents' => (int) Order::query()->where('payment_status', 'paid')
                ->whereBetween('paid_at', [$from, $to])->sum('one_time_cents'),
            'orders_in_period' => Order::query()->whereBetween('created_at', [$from, $to])->count(),
            'orders_by_status' => collect(Order::STATUSES)->mapWithKeys(fn ($s) => [$s => (int) ($byStatus[$s] ?? 0)]),
            'awaiting_payment_cents' => (int) Order::query()->where('status', 'awaiting_payment')->sum('one_time_cents'),
            'refund_due_count' => Order::query()->where('payment_status', 'refund_due')->count(),
        ]);
    }

    public function proposals(Request $request): JsonResponse
    {
        $this->authorizeAbility(Permissions::REPORTS_VIEW);
        [$from, $to] = $this->period($request);

        $sentInPeriod = Proposal::query()->whereBetween('sent_at', [$from, $to]);
        $sent = (clone $sentInPeriod)->count();
        $accepted = (clone $sentInPeriod)->where('status', 'accepted')->count();
        $declined = (clone $sentInPeriod)->where('status', 'declined')->count();
        $avgDays = (clone $sentInPeriod)->whereNotNull('accepted_at')->get(['sent_at', 'accepted_at'])
            ->avg(fn ($p) => $p->sent_at->diffInHours($p->accepted_at) / 24);
        $byStatus = Proposal::query()->selectRaw('status, count(*) as c')->groupBy('status')->pluck('c', 'status');

        return response()->json([
            'period' => ['from' => $from->toDateString(), 'to' => $to->toDateString()],
            'sent' => $sent,
            'accepted' => $accepted,
            'declined' => $declined,
            'pending' => $sent - $accepted - $declined,
            // Denominador: propostas enviadas no periodo. Nulo quando nao houve envio (nao inventar 0%).
            'acceptance_rate' => $sent > 0 ? round($accepted / $sent * 100, 1) : null,
            'avg_days_to_accept' => $avgDays !== null ? round((float) $avgDays, 1) : null,
            'by_status' => collect(Proposal::STATUSES)->mapWithKeys(fn ($s) => [$s => (int) ($byStatus[$s] ?? 0)]),
        ]);
    }

    /** @return array{0:Carbon,1:Carbon} */
    private function period(Request $request): array
    {
        $request->validate(['from' => ['nullable', 'date_format:Y-m-d'], 'to' => ['nullable', 'date_format:Y-m-d']]);
        $to = $request->query('to') ? Carbon::parse($request->query('to'))->endOfDay() : now()->endOfDay();
        $from = $request->query('from') ? Carbon::parse($request->query('from'))->startOfDay() : $to->copy()->subDays(29)->startOfDay();

        return [$from, $to];
    }
}
