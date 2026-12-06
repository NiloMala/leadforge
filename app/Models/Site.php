<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Site de proposta gerado para uma empresa prospectada. */
class Site extends TenantModel
{
    public const STATUSES = ['draft', 'published', 'unpublished', 'removed'];

    protected $hidden = ['workspace_id', 'preview_token'];

    protected $appends = ['url', 'preview_url'];

    protected function casts(): array
    {
        return [
            'content' => 'array',
            'published_at' => 'datetime',
            'unpublished_at' => 'datetime',
            'first_viewed_at' => 'datetime',
            'last_viewed_at' => 'datetime',
        ];
    }

    public function getUrlAttribute(): string
    {
        return config('leadforge.sites.scheme').'://'.$this->subdomain.'.'.config('leadforge.sites.domain');
    }

    public function getPreviewUrlAttribute(): string
    {
        return $this->url.'/?preview='.$this->preview_token;
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function messages(): HasMany
    {
        return $this->hasMany(SiteMessage::class);
    }
}
