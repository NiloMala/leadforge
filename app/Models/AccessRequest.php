<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Solicitacao de acesso feita na landing page. Dado da plataforma (nao e de tenant). */
class AccessRequest extends Model
{
    public const STATUSES = ['new', 'contacted', 'converted', 'discarded'];

    protected $guarded = ['id', 'status', 'handled_by', 'handled_at'];

    protected $hidden = ['ip_address'];

    protected function casts(): array
    {
        return ['handled_at' => 'datetime'];
    }
}
