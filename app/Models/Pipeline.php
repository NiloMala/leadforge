<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

class Pipeline extends TenantModel
{
    protected function casts(): array
    {
        return ['is_default' => 'boolean'];
    }

    public function stages(): HasMany
    {
        return $this->hasMany(PipelineStage::class)->orderBy('position');
    }
}
