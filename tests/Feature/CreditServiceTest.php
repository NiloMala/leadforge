<?php

namespace Tests\Feature;

use App\Exceptions\InsufficientCredits;
use App\Models\CreditLedgerEntry;
use App\Services\CreditService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use LogicException;
use Tests\Concerns\CreatesTenants;
use Tests\TestCase;

class CreditServiceTest extends TestCase
{
    use CreatesTenants, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedAccess();
    }

    public function test_reservation_reduces_available_and_cannot_exceed_balance(): void
    {
        [$ws] = $this->makeWorkspace();

        $this->inWorkspace($ws, function () {
            $credits = app(CreditService::class);
            $credits->grant(10, 'Teste');
            $credits->reserve(7, 'search', 1);

            $this->assertSame(3, $credits->available());
            $this->assertSame(10, $credits->balance());

            try {
                $credits->reserve(4, 'search', 2);
                $this->fail('Deveria falhar por saldo insuficiente.');
            } catch (InsufficientCredits $e) {
                $this->assertSame(4, $e->required);
                $this->assertSame(3, $e->available);
            }
        });
    }

    public function test_commit_debits_actual_usage_once_and_frees_the_rest(): void
    {
        [$ws] = $this->makeWorkspace();

        $this->inWorkspace($ws, function () {
            $credits = app(CreditService::class);
            $credits->grant(10, 'Teste');
            $reservation = $credits->reserve(5, 'search', 1);

            $this->assertSame(3, $credits->commit($reservation, 3, 'Uso'));
            $this->assertSame(3, $credits->commit($reservation, 5, 'Uso repetido'), 'commit e idempotente');

            $this->assertSame(7, $credits->balance());
            $this->assertSame(7, $credits->available());
            $this->assertSame(2, CreditLedgerEntry::query()->count());
        });
    }

    public function test_commit_never_charges_more_than_reserved(): void
    {
        [$ws] = $this->makeWorkspace();

        $this->inWorkspace($ws, function () {
            $credits = app(CreditService::class);
            $credits->grant(10, 'Teste');
            $reservation = $credits->reserve(2, 'audit', 1);

            $this->assertSame(2, $credits->commit($reservation, 99, 'Uso'));
            $this->assertSame(8, $credits->balance());
        });
    }

    public function test_release_returns_the_reserved_credits(): void
    {
        [$ws] = $this->makeWorkspace();

        $this->inWorkspace($ws, function () {
            $credits = app(CreditService::class);
            $credits->grant(10, 'Teste');
            $reservation = $credits->reserve(6, 'search', 1);
            $credits->release($reservation);
            $credits->release($reservation);

            $this->assertSame(10, $credits->available());
            $this->assertSame(10, $credits->balance());
        });
    }

    public function test_balances_are_per_workspace(): void
    {
        [$a] = $this->makeWorkspace('Alfa');
        [$b] = $this->makeWorkspace('Beta');
        $this->grantCredits($a, 50);

        $this->assertSame(50, $this->inWorkspace($a, fn () => app(CreditService::class)->available()));
        $this->assertSame(0, $this->inWorkspace($b, fn () => app(CreditService::class)->available()));
    }

    public function test_ledger_is_append_only_and_grants_must_be_positive(): void
    {
        [$ws] = $this->makeWorkspace();

        $this->inWorkspace($ws, function () {
            $credits = app(CreditService::class);
            $entry = $credits->grant(5, 'Teste');

            try {
                $entry->update(['description' => 'adulterado']);
                $this->fail('Ledger nao pode ser alterado.');
            } catch (LogicException) {
                $this->assertTrue(true);
            }

            $this->expectException(LogicException::class);
            $credits->grant(0, 'Invalido');
        });
    }

    public function test_grant_with_same_idempotency_key_is_applied_once(): void
    {
        [$ws] = $this->makeWorkspace();

        $this->inWorkspace($ws, function () {
            $credits = app(CreditService::class);
            $credits->grant(5, 'Teste', 'k');
            $credits->grant(5, 'Teste', 'k');

            $this->assertSame(5, $credits->balance());
        });
    }
}
