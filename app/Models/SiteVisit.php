<?php

namespace App\Models;

class SiteVisit extends TenantModel
{
    public $timestamps = false;

    protected function casts(): array
    {
        return ['visited_at' => 'datetime'];
    }
}
