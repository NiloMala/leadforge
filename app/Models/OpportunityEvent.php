<?php

namespace App\Models;

class OpportunityEvent extends TenantModel
{
    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return ['data' => 'array'];
    }
}
