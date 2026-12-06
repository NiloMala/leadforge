<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Recommendation extends TenantModel
{
    protected function casts(): array
    {
        return ['evidence_ids' => 'array', 'missing_information' => 'array'];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
