<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/** Trilha append-only: nao pode ser alterada nem apagada pela aplicacao. */
class AuditLog extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['metadata' => 'array', 'created_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Registros de auditoria sao imutaveis.'));
        static::deleting(fn () => throw new LogicException('Registros de auditoria sao imutaveis.'));
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
