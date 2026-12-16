<?php

namespace App\Models;

class ProspectIntake extends TenantModel
{
    public $timestamps = false;

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }
}
