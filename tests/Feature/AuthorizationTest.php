<?php

use App\Enums\Permission;
use App\Enums\Role;
use App\Models\User;

it('grants each built-in role exactly its default permissions', function (Role $role) {
    $user = userWithRole($role);

    foreach (Permission::cases() as $permission) {
        expect($user->can($permission->value))->toBe(
            in_array($permission, $role->defaultPermissions(), true),
            "{$role->value} / {$permission->value}",
        );
    }
})->with(Role::cases());

it('lets admins pass ability checks that are not permissions', function () {
    expect(userWithRole(Role::Admin)->can('some.future.ability'))->toBeTrue()
        ->and(userWithRole(Role::Manager)->can('some.future.ability'))->toBeFalse();
});

it('forbids pages the user has no permission for', function (string $routeName) {
    $this->actingAs(userWithRole(Role::Agent))->get(route($routeName))->assertForbidden();
})->with(['users.index', 'roles.index', 'warehouses.index', 'stock-adjustments.create', 'products.create', 'suppliers.index']);

it('shares only the signed-in user\'s permissions with the frontend', function () {
    $this->actingAs(userWithRole(Role::Cashier))
        ->get(route('dashboard'))
        ->assertInertia(fn ($page) => $page
            ->component('dashboard')
            ->where('auth.roles', ['cashier'])
            ->where('auth.permissions', fn ($permissions) => collect($permissions)->sort()->values()->all() === collect(Role::Cashier->defaultPermissions())->map->value->sort()->values()->all()));
});

it('lets a user without any role reach the dashboard but nothing else', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->get(route('dashboard'))->assertOk();
    $this->actingAs($user)->get(route('products.index'))->assertForbidden();
});
