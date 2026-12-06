<?php

namespace App\Models;

class CompanySource extends TenantModel
{
    protected function casts(): array
    {
        return [
            'license' => 'array',
            'payload' => 'array',
            'fetched_at' => 'datetime',
            'expires_at' => 'datetime',
        ];
    }
}
