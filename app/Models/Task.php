<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Task extends TenantModel
{
    protected function casts(): array
    {
        return ['due_at' => 'datetime', 'completed_at' => 'datetime'];
    }

    public function opportunity(): BelongsTo
    {
        return $this->belongsTo(Opportunity::class)->select(['id', 'title']);
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class)->select(['id', 'name', 'phone', 'instagram']);
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to')->select(['id', 'name']);
    }
}
