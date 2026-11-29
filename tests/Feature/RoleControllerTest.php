<?php

use App\Enums\Role;
use Spatie\Permission\Models\Role as SpatieRole;

it('creates a custom role with permissions', function () {
    $this->actingAs(userWithRole(Role::Admin))
        ->post(route('roles.store'), ['name' => 'checker', 'permissions' => ['stock.view', 'products.view']])
        ->assertSessionHasNoErrors();

    $role = SpatieRole::findByName('checker');
    expect($role->permissions->pluck('name')->sort()->values()->all())->toBe(['products.view', 'stock.view']);
});

it('rejects permissions that do not exist', function () {
    $this->actingAs(userWithRole(Role::Admin))
        ->post(route('roles.store'), ['name' => 'checker', 'permissions' => ['everything']])
        ->assertSessionHasErrors('permissions.0');
});

it('updates permissions of a built-in role but keeps its name', function () {
    $admin = userWithRole(Role::Admin);
    $cashier = SpatieRole::findByName('cashier');

    $this->actingAs($admin)
        ->put(route('roles.update', $cashier), ['name' => 'till', 'permissions' => ['products.view']])
        ->assertSessionHasNoErrors();

    $cashier->refresh();
    expect($cashier->name)->toBe('cashier')
        ->and($cashier->permissions->pluck('name')->all())->toBe(['products.view']);
});

it('never changes the admin role', function () {
    $admin = userWithRole(Role::Admin);
    $adminRole = SpatieRole::findByName('admin');
    $before = $adminRole->permissions()->count();

    $this->actingAs($admin)->put(route('roles.update', $adminRole), ['name' => 'admin', 'permissions' => []]);

    expect($adminRole->permissions()->count())->toBe($before);
});

it('refuses to delete built-in roles', function () {
    $admin = userWithRole(Role::Admin);

    $this->actingAs($admin)->delete(route('roles.destroy', SpatieRole::findByName('agent')));

    expect(SpatieRole::query()->where('name', 'agent')->exists())->toBeTrue();
});

it('deletes an unused custom role', function () {
    $admin = userWithRole(Role::Admin);
    $custom = SpatieRole::create(['name' => 'temp', 'guard_name' => 'web']);

    $this->actingAs($admin)->delete(route('roles.destroy', $custom));

    expect(SpatieRole::query()->where('name', 'temp')->exists())->toBeFalse();
});
