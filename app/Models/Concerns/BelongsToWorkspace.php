<?php

namespace App\Models\Concerns;

use App\Exceptions\CrossTenantWriteException;
use App\Models\Workspace;
use App\Tenancy\CurrentWorkspace;
use App\Tenancy\WorkspaceScope;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Isola o modelo por workspace: leitura filtrada por escopo global (falha fechada sem contexto)
 * e gravacao sempre no workspace do contexto.
 */
trait BelongsToWorkspace
{
    public static function bootBelongsToWorkspace(): void
    {
        static::addGlobalScope(new WorkspaceScope());

        static::creating(function ($model): void {
            $current = app(CurrentWorkspace::class)->requireId();
            if ($model->workspace_id === null) {
                $model->workspace_id = $current;
            } elseif ((int) $model->workspace_id !== $current) {
                throw new CrossTenantWriteException();
            }
        });
    }

    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }
}
