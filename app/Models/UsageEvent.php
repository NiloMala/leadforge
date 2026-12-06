<?php

namespace App\Models;

class UsageEvent extends TenantModel
{
    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return ['meta' => 'array'];
    }
}
