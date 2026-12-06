<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use App\Support\Permissions;
use Illuminate\Database\Seeder;

/** Sincroniza permissoes e papeis com App\Support\Permissions. Idempotente; seguro em producao. */
class AccessSeeder extends Seeder
{
    public function run(): void
    {
        foreach (Permissions::labels() as $key => $label) {
            Permission::query()->updateOrCreate(['key' => $key], ['label' => $label]);
        }

        foreach (Permissions::roles() as $key => $definition) {
            $role = Role::query()->updateOrCreate(['key' => $key], ['name' => $definition['name']]);
            $role->permissions()->sync(
                Permission::query()->whereIn('key', $definition['permissions'])->pluck('id')->all()
            );
        }
    }
}
