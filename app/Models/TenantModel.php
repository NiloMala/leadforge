<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;

/** Base de todo modelo com dados de tenant. workspace_id nunca e atribuivel em massa. */
abstract class TenantModel extends Model
{
    use BelongsToWorkspace;

    protected $guarded = ['id', 'workspace_id'];

    protected $hidden = ['workspace_id'];
}
