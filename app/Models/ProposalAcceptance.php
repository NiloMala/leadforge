<?php

namespace App\Models;

class ProposalAcceptance extends TenantModel
{
    protected function casts(): array
    {
        return ['accepted_at' => 'datetime'];
    }
}
