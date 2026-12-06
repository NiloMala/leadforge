<?php

namespace App\Models;

class SiteMessage extends TenantModel
{
    protected function casts(): array
    {
        return ['sent_at' => 'datetime'];
    }
}
