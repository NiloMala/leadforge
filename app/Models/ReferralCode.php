<?php

namespace App\Models;

use Illuminate\Support\Str;

class ReferralCode extends TenantModel
{
    /** Codigo do workspace atual; cria na primeira consulta. Sem caracteres ambiguos (0/O, 1/I). */
    public static function forCurrentWorkspace(): self
    {
        $existing = static::query()->first();
        if ($existing) {
            return $existing;
        }

        do {
            $code = '';
            for ($i = 0; $i < 8; $i++) {
                $code .= 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789'[random_int(0, 31)];
            }
        } while (static::withoutGlobalScopes()->where('code', $code)->exists());

        return static::create(['code' => $code]);
    }
}
