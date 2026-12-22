<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Showcase extends TenantModel
{
    protected function casts(): array
    {
        return ['first_viewed_at' => 'datetime', 'last_viewed_at' => 'datetime', 'video_authorized_at' => 'datetime'];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function url(): string
    {
        return config('leadforge.sites.scheme', 'https').'://'.config('leadforge.sites.app_host').'/apresentacao/'.$this->token;
    }

    /** Lead quente: abriu mais de uma vez, ficou 1 min ou mais, assistiu 20 s do video ou clicou no botao. */
    public function isHot(): bool
    {
        return $this->cta_clicks > 0 || $this->views_count >= 2 || $this->total_seconds >= 60 || $this->video_seconds >= 20;
    }
}
