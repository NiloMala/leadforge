<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ReferralConversion extends TenantModel
{
    public const STATUSES = ['pending', 'approved', 'paid', 'reversed'];

    protected $guarded = ['id', 'workspace_id', 'status', 'approved_at', 'payout_at', 'reversed_at', 'reversal_reason', 'created_by'];

    protected function casts(): array
    {
        return [
            'commission_percent' => 'float',
            'paid_on' => 'date:Y-m-d',
            'approved_at' => 'datetime',
            'payout_at' => 'datetime',
            'reversed_at' => 'datetime',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(PartnerProduct::class, 'partner_product_id');
    }
}
