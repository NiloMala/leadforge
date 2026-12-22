<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Company extends TenantModel
{
    protected $appends = ['phone_kind', 'whatsapp_likely'];

    public function getPhoneKindAttribute(): string
    {
        return \App\Support\Normalize::phoneKind($this->phone);
    }

    public function getWhatsappLikelyAttribute(): bool
    {
        return $this->phone_kind === 'mobile';
    }

    /** Fixo: o campo estruturado ou, para empresas antigas, o telefone principal quando ele e fixo. */
    public function getLandlineAttribute(?string $value): ?string
    {
        return $value ?: ($this->phone_kind === 'landline' ? $this->phone : null);
    }

    protected function casts(): array
    {
        return [
            'is_demo' => 'boolean',
            'segment_inferred' => 'boolean',
            'do_not_contact' => 'boolean',
            'do_not_contact_at' => 'datetime',
            'contacted_at' => 'datetime',
            'replied_at' => 'datetime',
            'rating' => 'float',
            'review_count' => 'integer',
            'verified_at' => 'datetime',
            'instagram_followers' => 'integer',
            'instagram_last_post_on' => 'date:Y-m-d',
            'online_booking' => 'boolean',
            'specialties' => 'array',
            'channels' => 'array',
        ];
    }

    public function sources(): HasMany
    {
        return $this->hasMany(CompanySource::class);
    }

    public function audits(): HasMany
    {
        return $this->hasMany(SiteAudit::class);
    }

    public function scores(): HasMany
    {
        return $this->hasMany(OpportunityScore::class);
    }

    public function latestScore(): HasOne
    {
        return $this->hasOne(OpportunityScore::class)->latestOfMany();
    }

    public function recommendations(): HasMany
    {
        return $this->hasMany(Recommendation::class);
    }

    public function intakes(): HasMany
    {
        return $this->hasMany(ProspectIntake::class)->latest('id');
    }

    public function opportunities(): HasMany
    {
        return $this->hasMany(Opportunity::class);
    }
}
