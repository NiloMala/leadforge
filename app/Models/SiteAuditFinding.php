<?php

namespace App\Models;

class SiteAuditFinding extends TenantModel
{
    protected function casts(): array
    {
        return ['observed_at' => 'datetime'];
    }
}
