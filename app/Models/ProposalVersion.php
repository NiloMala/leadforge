<?php

namespace App\Models;

class ProposalVersion extends TenantModel
{
    protected function casts(): array
    {
        return ['content' => 'array', 'locked_at' => 'datetime'];
    }

    public function isLocked(): bool
    {
        return $this->locked_at !== null;
    }
}
