<?php

use App\Enums\Role;
use App\Models\User;
use Illuminate\Support\Facades\Hash;

it('creates a user with roles', function () {
    $this->actingAs(userWithRole(Role::Admin))
        ->post(route('users.store'), [
            'name' => 'Juan Cashier',
            'email' => 'juan@example.com',
            'password' => 'secret-password',
            'password_confirmation' => 'secret-password',
            'is_active' => true,
            'roles' => ['cashier'],
        ])
        ->assertRedirect(route('users.index'));

    $user = User::query()->where('email', 'juan@example.com')->firstOrFail();
    expect($user->hasRole('cashier'))->toBeTrue()
        ->and(Hash::check('secret-password', $user->password))->toBeTrue();
});

it('keeps the password when an edit leaves it blank', function () {
    $user = userWithRole(Role::Cashier);
    $originalHash = $user->password;

    $this->actingAs(userWithRole(Role::Admin))
        ->put(route('users.update', $user), [
            'name' => 'New Name',
            'email' => $user->email,
            'password' => '',
            'password_confirmation' => '',
            'is_active' => true,
            'roles' => ['agent'],
        ])
        ->assertSessionHasNoErrors();

    $user->refresh();
    expect($user->password)->toBe($originalHash)
        ->and($user->getRoleNames()->all())->toBe(['agent']);
});

it('stops admins from deactivating themselves', function () {
    $admin = userWithRole(Role::Admin);

    $this->actingAs($admin)
        ->put(route('users.update', $admin), [
            'name' => $admin->name,
            'email' => $admin->email,
            'is_active' => false,
            'roles' => ['admin'],
        ])
        ->assertSessionHasErrors(['is_active' => 'You cannot deactivate your own account.']);

    expect($admin->fresh()->is_active)->toBeTrue();
});

it('rejects an unknown role', function () {
    $this->actingAs(userWithRole(Role::Admin))
        ->post(route('users.store'), [
            'name' => 'X',
            'email' => 'x@example.com',
            'password' => 'secret-password',
            'password_confirmation' => 'secret-password',
            'roles' => ['superuser'],
        ])
        ->assertSessionHasErrors('roles.0');
});

it('forbids managers from managing users', function () {
    $this->actingAs(userWithRole(Role::Manager))
        ->get(route('users.create'))
        ->assertForbidden();
});
