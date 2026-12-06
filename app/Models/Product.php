<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

class Product extends TenantModel
{
    protected function casts(): array
    {
        return ['segments' => 'array', 'available' => 'boolean', 'is_demo' => 'boolean'];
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
