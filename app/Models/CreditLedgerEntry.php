<?php

namespace App\Models;

use LogicException;

class CreditLedgerEntry extends TenantModel
{
    public const UPDATED_AT = null;

    protected $table = 'credit_ledger';

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('O ledger de creditos e append-only.'));
        static::deleting(fn () => throw new LogicException('O ledger de creditos e append-only.'));
    }
}
