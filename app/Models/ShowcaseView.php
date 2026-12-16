<?php

namespace App\Models;

class ShowcaseView extends TenantModel
{
    public $timestamps = false;

    protected function casts(): array
    {
        return ['started_at' => 'datetime', 'last_seen_at' => 'datetime', 'cta_clicked' => 'boolean'];
    }
}
