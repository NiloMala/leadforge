<?php

namespace App\Models;

class BlockedLead extends TenantModel
{
    protected $hidden = ['workspace_id', 'name_key', 'city_key', 'created_by', 'updated_at'];
}
