<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

class Product extends TenantModel
{
    protected $appends = ['partner'];

    protected function casts(): array
    {
        return ['segments' => 'array', 'available' => 'boolean', 'is_demo' => 'boolean'];
    }

    /**
     * Dados de indicacao quando o produto vem de um SaaS parceiro: link com o codigo do workspace e comissao.
     * Nulo para produtos proprios.
     *
     * @return array<string,mixed>|null
     */
    public function getPartnerAttribute(): ?array
    {
        if (! $this->partner_product_id) {
            return null;
        }
        $partner = PartnerProduct::query()->find($this->partner_product_id);
        if ($partner === null) {
            return null;
        }

        return [
            'commission_percent' => $partner->commission_percent,
            'landing_url' => $partner->landing_url,
            'demo_url' => $partner->demo_url,
            'video_url' => $partner->video_url,
            'referral_url' => $partner->referralUrl(ReferralCode::forCurrentWorkspace()->code),
            'active' => $partner->active,
        ];
    }

    public function prices(): HasMany
    {
        return $this->hasMany(ProductPrice::class);
    }

    public function priceCents(string $kind): ?int
    {
        $price = $this->relationLoaded('prices')
            ? $this->prices->firstWhere('kind', $kind)
            : $this->prices()->where('kind', $kind)->first();

        return $price?->amount_cents;
    }

    /** Valor de referencia de 12 meses: implantacao + 12 mensalidades (centavos). */
    public function referenceValueCents(): int
    {
        return (int) $this->priceCents('setup') + 12 * (int) $this->priceCents('recurring');
    }
}
