<?php

namespace App\Models;

class OpportunityScore extends TenantModel
{
    protected function casts(): array
    {
        return ['dimensions' => 'array', 'incomplete' => 'boolean'];
    }

    public function company(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Company::class);
    }
}
