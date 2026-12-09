<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Proposal extends TenantModel
{
    public const STATUSES = ['draft', 'sent', 'accepted', 'declined', 'canceled'];

    protected $hidden = ['workspace_id', 'token_hash'];

    protected function casts(): array
    {
        return [
            'valid_until' => 'date:Y-m-d',
            'token_revoked_at' => 'datetime',
            'sent_at' => 'datetime',
            'accepted_at' => 'datetime',
            'declined_at' => 'datetime',
            'canceled_at' => 'datetime',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function versions(): HasMany
    {
        return $this->hasMany(ProposalVersion::class)->orderByDesc('version');
    }

    public function acceptance(): HasOne
    {
        return $this->hasOne(ProposalAcceptance::class);
    }

    public function order(): HasOne
    {
        return $this->hasOne(Order::class);
    }

    public function currentVersion(): ProposalVersion
    {
        return ProposalVersion::query()->where('proposal_id', $this->id)->where('version', $this->current_version)->firstOrFail();
    }

    public function isExpired(): bool
    {
        return $this->valid_until !== null && $this->valid_until->endOfDay()->isPast();
    }
}
