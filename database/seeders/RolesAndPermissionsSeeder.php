<?php

namespace Database\Seeders;

use App\Enums\Permission;
use App\Enums\Role;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission as PermissionModel;
use Spatie\Permission\Models\Role as RoleModel;
use Spatie\Permission\PermissionRegistrar;

/**
 * Creates every permission and the built-in roles. Safe to re-run after an upgrade:
 * new roles get their full defaults, existing roles only receive permissions that did not exist before,
 * so permissions an admin removed on purpose stay removed.
 */
class RolesAndPermissionsSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $newPermissions = [];

        foreach (Permission::cases() as $permission) {
            if (PermissionModel::findOrCreate($permission->value, 'web')->wasRecentlyCreated) {
                $newPermissions[] = $permission->value;
            }
        }

        // Model events may be muted while seeding, so the registrar cannot be relied on to refresh itself.
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (Role::cases() as $role) {
            $roleModel = RoleModel::findOrCreate($role->value, 'web');
            $defaults = array_map(fn (Permission $permission): string => $permission->value, $role->defaultPermissions());

            if ($roleModel->wasRecentlyCreated || $role === Role::Admin) {
                $roleModel->syncPermissions($defaults);
            } elseif ($granted = array_values(array_intersect($defaults, $newPermissions))) {
                $roleModel->givePermissionTo($granted);
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
