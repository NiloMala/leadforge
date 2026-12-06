<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Opportunity extends TenantModel
{
    protected function casts(): array
    {
        return [
            'expected_close_date' => 'date:Y-m-d',
            'last_interaction_at' => 'datetime',
            'closed_at' => 'datetime',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function stage(): BelongsTo
    {
        return $this->belongsTo(PipelineStage::class, 'stage_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id')->select(['id', 'name']);
    }

    public function events(): HasMany
    {
        return $this->hasMany(OpportunityEvent::class)->latest('id');
    }

    public function notes(): HasMany
    {
        return $this->hasMany(Note::class)->latest('id');
    }

    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class);
    }
}
