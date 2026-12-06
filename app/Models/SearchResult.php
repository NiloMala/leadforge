<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SearchResult extends TenantModel
{
    protected function casts(): array
    {
        return ['payload' => 'array'];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function matchCompany(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'match_company_id');
    }
}
