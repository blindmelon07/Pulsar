<?php

namespace App\Http\Controllers;

use App\Enums\Permission;
use App\Enums\Role as RoleName;
use App\Http\Requests\RoleRequest;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\Permission\Models\Role;

class RoleController extends Controller
{
    public function index(): Response
    {
        $permissionGroups = collect(Permission::cases())
            ->groupBy(fn (Permission $permission): string => $permission->group())
            ->map(fn ($permissions, string $group): array => [
                'group' => $group,
                'permissions' => $permissions->map(fn (Permission $permission): array => [
                    'name' => $permission->value,
                    'label' => $permission->label(),
                ])->values(),
            ])
            ->values();

        return Inertia::render('roles/index', [
            'roles' => Role::query()
                ->with('permissions:id,name')
                ->withCount('users')
                ->orderBy('name')
                ->get()
                ->map(fn (Role $role): array => [
                    'id' => $role->id,
                    'name' => $role->name,
                    'users_count' => (int) $role->getAttribute('users_count'),
                    'is_locked' => $role->name === RoleName::Admin->value,
                    'permissions' => $role->permissions->pluck('name'),
                ]),
            'permissionGroups' => $permissionGroups,
        ]);
    }

    public function store(RoleRequest $request): RedirectResponse
    {
        $role = Role::create(['name' => $request->validated('name'), 'guard_name' => 'web']);
        $role->syncPermissions($request->validated('permissions', []));

        Inertia::flash('toast', ['type' => 'success', 'message' => "Role {$role->name} created."]);

        return back();
    }

    public function update(RoleRequest $request, Role $role): RedirectResponse
    {
        if ($role->name === RoleName::Admin->value) {
            Inertia::flash('toast', ['type' => 'error', 'message' => 'The admin role always has every permission.']);

            return back();
        }

        if (RoleName::tryFrom($role->name) === null) {
            $role->update(['name' => $request->validated('name')]);
        }

        $role->syncPermissions($request->validated('permissions', []));

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Role updated.']);

        return back();
    }

    public function destroy(Role $role): RedirectResponse
    {
        $isBuiltIn = RoleName::tryFrom($role->name) !== null;

        if ($isBuiltIn || $role->users()->exists()) {
            Inertia::flash('toast', ['type' => 'error', 'message' => 'Built-in roles and roles with users cannot be deleted.']);

            return back();
        }

        $role->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Role deleted.']);

        return back();
    }
}
