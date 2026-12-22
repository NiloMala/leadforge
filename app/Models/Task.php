<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Task extends TenantModel
{
    protected $appends = ['whatsapp_url'];

    protected function casts(): array
    {
        return ['due_at' => 'datetime', 'completed_at' => 'datetime'];
    }

    /** Link wa.me com a mensagem pronta, quando a tarefa tem mensagem e a empresa carregada tem telefone. */
    public function getWhatsappUrlAttribute(): ?string
    {
        if (! $this->message || ! $this->relationLoaded('company') || $this->company === null) {
            return null;
        }

        return \App\Support\ApproachMessage::whatsappUrl($this->company->phone, $this->message);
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
