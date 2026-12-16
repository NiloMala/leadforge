<?php

namespace App\Models;

class ApiIntegration extends TenantModel
{
    protected function casts(): array
    {
        return ['revoked_at' => 'datetime'];
    }
}
