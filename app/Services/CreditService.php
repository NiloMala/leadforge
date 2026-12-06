<?php

namespace App\Services;

use App\Exceptions\InsufficientCredits;
use App\Models\CreditLedgerEntry;
use App\Models\CreditReservation;
use App\Models\UsageEvent;
use App\Models\Workspace;
use App\Tenancy\CurrentWorkspace;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Ledger de creditos com reserva antes da execucao, debito apos sucesso e liberacao da reserva
 * nao usada. A linha do workspace e bloqueada (SELECT ... FOR UPDATE) durante reserva/commit para
 * impedir saldo negativo sob concorrencia. Opera sempre no workspace do contexto.
 */
final class CreditService
{
    public function __construct(private readonly CurrentWorkspace $current)
    {
    }

    public function balance(): int
    {
        return (int) CreditLedgerEntry::query()->sum('amount');
    }

    public function reserved(): int
    {
        return (int) CreditReservation::query()->where('status', 'reserved')->sum('amount');
    }

    public function available(): int
    {
        return $this->balance() - $this->reserved();
    }

    public function grant(int $amount, string $description, ?string $idempotencyKey = null): CreditLedgerEntry
    {
        if ($amount <= 0) {
            throw new LogicException('Concessao de creditos deve ser positiva.');
        }

        return DB::transaction(function () use ($amount, $description, $idempotencyKey) {
            $this->lockWorkspace();
            if ($idempotencyKey && ($existing = CreditLedgerEntry::query()->where('idempotency_key', $idempotencyKey)->first())) {
                return $existing;
            }

            return CreditLedgerEntry::create([
                'type' => 'grant',
                'amount' => $amount,
                'balance_after' => $this->balance() + $amount,
                'description' => $description,
                'idempotency_key' => $idempotencyKey,
            ]);
        });
    }

    /** @throws InsufficientCredits */
    public function reserve(int $amount, string $referenceType, int $referenceId): CreditReservation
    {
        return DB::transaction(function () use ($amount, $referenceType, $referenceId) {
            $this->lockWorkspace();
            $available = $this->available();
            if ($available < $amount) {
                throw new InsufficientCredits($amount, $available);
            }

            return CreditReservation::create([
                'amount' => $amount,
                'status' => 'reserved',
                'reference_type' => $referenceType,
                'reference_id' => $referenceId,
            ]);
        });
    }

    public function findReservation(string $referenceType, int $referenceId): ?CreditReservation
    {
        return CreditReservation::query()
            ->where('reference_type', $referenceType)
            ->where('reference_id', $referenceId)
            ->latest('id')
            ->first();
    }

    /** Debita o consumo real (<= reservado) e libera o restante. Idempotente. */
    public function commit(CreditReservation $reservation, int $actual, string $description): int
    {
        return DB::transaction(function () use ($reservation, $actual, $description) {
            $this->lockWorkspace();
            $reservation = CreditReservation::query()->lockForUpdate()->findOrFail($reservation->id);
            if ($reservation->status !== 'reserved') {
                return (int) $reservation->committed_amount;
            }

            $charged = max(0, min($actual, (int) $reservation->amount));
            if ($charged > 0) {
                CreditLedgerEntry::create([
                    'type' => 'debit',
                    'amount' => -$charged,
                    'balance_after' => $this->balance() - $charged,
                    'reference_type' => $reservation->reference_type,
                    'reference_id' => $reservation->reference_id,
                    'description' => $description,
                    'idempotency_key' => 'reservation:'.$reservation->id,
                ]);
            }
            $reservation->update(['status' => 'committed', 'committed_amount' => $charged]);

            return $charged;
        });
    }

    /** Estorna a reserva inteira (falha/cancelamento). Idempotente. */
    public function release(CreditReservation $reservation): void
    {
        DB::transaction(function () use ($reservation) {
            $this->lockWorkspace();
            $reservation = CreditReservation::query()->lockForUpdate()->findOrFail($reservation->id);
            if ($reservation->status === 'reserved') {
                $reservation->update(['status' => 'released']);
            }
        });
    }

    /** @param array<string,mixed> $meta */
    public function recordUsage(string $kind, string $provider, int $units, int $credits, int $costCents = 0, array $meta = []): UsageEvent
    {
        return UsageEvent::create([
            'kind' => $kind,
            'provider' => $provider,
            'units' => $units,
            'credits' => $credits,
            'cost_cents' => $costCents,
            'meta' => $meta ?: null,
        ]);
    }

    private function lockWorkspace(): void
    {
        Workspace::query()->whereKey($this->current->requireId())->lockForUpdate()->first();
    }
}
