<?php

namespace App\Services;

use App\Models\Order;
use App\Models\Proposal;
use App\Models\ProposalVersion;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Pedido de servico e onboarding (PRD secoes 12-13). Pagamento confirmado so por acao autorizada do
 * workspace (futuramente por webhook autenticado do provedor); retorno visual de checkout nunca confirma.
 */
final class OrderService
{
    public function __construct(private readonly AuditLogger $audit)
    {
    }

    /** Provisionamento idempotente: uma proposta gera no maximo um pedido. */
    public function createFromProposal(Proposal $proposal, ProposalVersion $version): Order
    {
        $existing = Order::query()->where('proposal_id', $proposal->id)->first();
        if ($existing) {
            return $existing;
        }

        $order = Order::create([
            'proposal_id' => $proposal->id,
            'proposal_version' => $version->version,
            'company_id' => $proposal->company_id,
            'opportunity_id' => $proposal->opportunity_id,
            'number' => 'O-'.substr($proposal->number, 2),
            'status' => 'awaiting_payment',
            'payment_status' => 'pending',
            'one_time_cents' => $version->one_time_cents,
            'recurring_cents' => $version->recurring_cents,
            'checklist' => Order::blankChecklist(),
        ]);
        $this->audit->record('order.created', $order, ['proposal_id' => $proposal->id]);

        return $order;
    }

    public function confirmPayment(Order $order, ?string $reference): Order
    {
        if ($order->status === 'canceled') {
            throw ValidationException::withMessages(['status' => 'Pedido cancelado.']);
        }
        if ($order->payment_status === 'paid') {
            return $order; // idempotente
        }
        if ($order->payment_status !== 'pending') {
            throw ValidationException::withMessages(['payment_status' => 'Pagamento nao esta pendente.']);
        }

        return DB::transaction(function () use ($order, $reference) {
            $order->forceFill([
                'payment_status' => 'paid',
                'paid_at' => now(),
                'payment_reference' => $reference ? mb_substr($reference, 0, 120) : null,
                'checklist' => $this->mark($order->checklist, 'pagamento', true),
            ]);
            if ($order->status === 'awaiting_payment') {
                $order->status = 'onboarding';
            }
            $this->settle($order);
            $order->save();
            $this->audit->record('order.payment_confirmed', $order);

            return $order;
        });
    }

    public function setChecklistItem(Order $order, string $key, bool $done): Order
    {
        if (! array_key_exists($key, Order::CHECKLIST)) {
            throw ValidationException::withMessages(['key' => 'Item de checklist invalido.']);
        }
        if ($key === 'pagamento') {
            throw ValidationException::withMessages(['key' => 'O item de pagamento so muda pela confirmacao de pagamento.']);
        }
        if ($order->status === 'canceled') {
            throw ValidationException::withMessages(['status' => 'Pedido cancelado.']);
        }

        $order->checklist = $this->mark($order->checklist, $key, $done);
        $this->settle($order);
        $order->save();
        $this->audit->record('order.checklist_updated', $order, ['key' => $key, 'done' => $done]);

        return $order;
    }

    public function cancel(Order $order, string $reason): Order
    {
        if ($order->status === 'canceled') {
            return $order;
        }
        $order->forceFill([
            'status' => 'canceled',
            'canceled_at' => now(),
            'cancel_reason' => mb_substr($reason, 0, 300),
            // Pago e cancelado: gera pendencia de reembolso com fluxo proprio.
            'payment_status' => $order->payment_status === 'paid' ? 'refund_due' : $order->payment_status,
        ])->save();
        $this->audit->record('order.canceled', $order, ['reason' => $reason]);

        return $order;
    }

    public function registerRefund(Order $order): Order
    {
        if ($order->payment_status === 'refunded') {
            return $order;
        }
        if ($order->payment_status !== 'refund_due') {
            throw ValidationException::withMessages(['payment_status' => 'Nao ha reembolso pendente neste pedido.']);
        }
        $order->forceFill(['payment_status' => 'refunded'])->save();
        $this->audit->record('order.refunded', $order);

        return $order;
    }

    /** Conclui o pedido quando todo o checklist esta fechado (ou reabre se algo foi desmarcado). */
    private function settle(Order $order): void
    {
        if ($order->status === 'canceled') {
            return;
        }
        $allDone = collect($order->checklist)->every(fn ($i) => $i['done']);
        if ($allDone && $order->payment_status === 'paid') {
            $order->status = 'completed';
            $order->completed_at ??= now();
        } elseif ($order->status === 'completed') {
            $order->status = 'onboarding';
            $order->completed_at = null;
        }
    }

    /**
     * @param list<array<string,mixed>> $checklist
     * @return list<array<string,mixed>>
     */
    private function mark(array $checklist, string $key, bool $done): array
    {
        return array_map(function (array $item) use ($key, $done) {
            if ($item['key'] === $key) {
                $item['done'] = $done;
                $item['done_at'] = $done ? now()->toIso8601String() : null;
            }

            return $item;
        }, $checklist);
    }
}
