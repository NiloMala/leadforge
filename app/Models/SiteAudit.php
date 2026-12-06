<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SiteAudit extends TenantModel
{
    protected function casts(): array
    {
        return ['summary' => 'array', 'finished_at' => 'datetime'];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function findings(): HasMany
    {
        return $this->hasMany(SiteAuditFinding::class);
    }
}
