<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Note extends TenantModel
{
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id')->select(['id', 'name']);
    }
}
