<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** SaaS parceiro que os assinantes podem indicar e receber comissao. Dado da plataforma (nao e de tenant). */
class PartnerProduct extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['segments' => 'array', 'active' => 'boolean', 'commission_percent' => 'float'];
    }

    /** Link de contratacao com o codigo de indicacao do workspace. */
    public function referralUrl(string $code): string
    {
        $separator = str_contains($this->landing_url, '?') ? '&' : '?';

        return $this->landing_url.$separator.'ref='.rawurlencode($code);
    }
}
