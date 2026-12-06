<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

class Search extends TenantModel
{
    protected function casts(): array
    {
        return [
            'filters' => 'array',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    public function results(): HasMany
    {
        return $this->hasMany(SearchResult::class);
    }
}
