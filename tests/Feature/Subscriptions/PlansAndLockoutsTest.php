<?php

use App\Enums\Plan;
use App\Enums\Role;
use App\Models\Category;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    $this->admin = userWithRole(Role::Admin);
});

/**
 * @param  array<string, mixed>  $attributes
 */
function updateTestTenant(array $attributes): Tenant
{
    /** @var Tenant $tenant */
    $tenant = tenant();
    $tenant->update($attributes);

    return $tenant;
}

it('keeps modules outside the plan closed, even for admins, and hides their menus', function () {
    updateTestTenant(['plan' => Plan::Basic, 'paid_until' => now()->addMonth()]);

    $this->actingAs($this->admin)->get(route('purchase-orders.index'))->assertRedirect(route('dashboard'));
    $this->actingAs($this->admin)->get(route('reports.builder'))->assertRedirect(route('dashboard'));
    $this->actingAs($this->admin)->get(route('trips.index'))->assertRedirect(route('dashboard'));
    $this->actingAs($this->admin)->get(route('sales.index'))->assertOk();

    $this->actingAs($this->admin)->get(route('dashboard'))->assertInertia(fn ($page) => $page
        ->where('modules', [])
        ->where('subscription.plan', 'basic')
        ->where('auth.permissions', fn ($permissions) => in_array('sales.view', $permissions->all(), true)
            && ! in_array('purchases.view', $permissions->all(), true)
            && ! in_array('payroll.manage', $permissions->all(), true)));

    updateTestTenant(['plan' => Plan::Business]);
    $this->actingAs($this->admin)->get(route('purchase-orders.index'))->assertOk();
    $this->actingAs($this->admin)->get(route('trips.index'))->assertRedirect(route('dashboard'));
});

it('limits the Basic plan to one active warehouse', function () {
    updateTestTenant(['plan' => Plan::Basic, 'paid_until' => now()->addMonth()]);
    Warehouse::factory()->create();

    $this->actingAs($this->admin)->post(route('warehouses.store'), ['code' => 'WH-2', 'name' => 'Second', 'type' => 'branch', 'is_active' => true]);
    expect(Warehouse::query()->count())->toBe(1);

    updateTestTenant(['plan' => Plan::Business]);
    $this->actingAs($this->admin)->post(route('warehouses.store'), ['code' => 'WH-2', 'name' => 'Second', 'type' => 'branch', 'is_active' => true])
        ->assertSessionHasNoErrors();
    expect(Warehouse::query()->count())->toBe(2);
});

it('limits active users per plan, including reactivating an account', function () {
    config(['pulsar.billing.user_limits.basic' => 2]);
    updateTestTenant(['plan' => Plan::Basic, 'paid_until' => now()->addMonth()]);
    $inactive = User::factory()->create(['is_active' => false]);
    User::factory()->create();
    $newUser = fn (string $email): array => [
        'name' => 'New User', 'email' => $email, 'password' => 'secret-password', 'password_confirmation' => 'secret-password',
        'is_active' => true, 'roles' => ['cashier'],
    ];

    $this->actingAs($this->admin)->post(route('users.store'), $newUser('one@example.com'))
        ->assertSessionHas('inertia.flash_data.toast.type', 'error');
    $this->actingAs($this->admin)->put(route('users.update', $inactive), ['name' => $inactive->name, 'email' => $inactive->email, 'is_active' => true, 'roles' => []]);
    expect(User::query()->where('email', 'one@example.com')->exists())->toBeFalse()
        ->and($inactive->refresh()->is_active)->toBeFalse();

    $this->actingAs($this->admin)->post(route('users.store'), [...$newUser('two@example.com'), 'is_active' => false])
        ->assertRedirect(route('users.index'));

    updateTestTenant(['plan' => Plan::Enterprise]);
    $this->actingAs($this->admin)->post(route('users.store'), $newUser('three@example.com'))->assertRedirect(route('users.index'));
    expect(User::query()->where('email', 'three@example.com')->value('is_active'))->toBeTrue();
});

it('shows usage on the billing page and refuses to sell a plan the business has outgrown', function () {
    config(['services.paymongo.secret_key' => 'sk_test_123']);
    Http::fake();
    Warehouse::factory()->count(2)->create();

    $this->actingAs($this->admin)->get(route('billing.index'))->assertInertia(fn ($page) => $page
        ->where('modules', fn ($modules) => $modules->keys()->first() === 0)
        ->where('moduleLabels.purchasing', 'Purchasing and suppliers')
        ->where('limits.usage.warehouses', 2)
        ->where('limits.limits.warehouses', null)
        ->where('limits.problems.business', [])
        ->where('limits.problems.basic', ['You have 2 active warehouses; the Basic plan allows 1. Deactivate 1 first.']));

    $this->actingAs($this->admin)->post(route('billing.checkout'), ['plan' => 'basic', 'months' => 1])
        ->assertSessionHasErrors(['plan' => 'You have 2 active warehouses; the Basic plan allows 1. Deactivate 1 first.']);
    Http::assertNothingSent();
});

it('gives full use during the trial and grace period, then turns read-only except billing', function () {
    updateTestTenant(['plan' => null, 'paid_until' => null, 'trial_ends_at' => now()->addDays(3)]);
    $this->actingAs($this->admin)->get(route('payroll-runs.index'))->assertOk()
        ->assertInertia(fn ($page) => $page->where('subscription.status', 'trialing')->where('subscription.plan', 'enterprise'));

    updateTestTenant(['trial_ends_at' => now()->subDays(3)]);
    $this->actingAs($this->admin)->post(route('categories.store'), ['name' => 'In grace'])->assertSessionHasNoErrors();
    expect(Category::query()->where('name', 'In grace')->exists())->toBeTrue();

    updateTestTenant(['trial_ends_at' => now()->subDays(8)]);
    $this->actingAs($this->admin)->from(route('categories.index'))->post(route('categories.store'), ['name' => 'Read only'])
        ->assertRedirect(route('categories.index'));
    expect(Category::query()->where('name', 'Read only')->exists())->toBeFalse();

    $this->actingAs($this->admin)->get(route('categories.index'))->assertOk()
        ->assertInertia(fn ($page) => $page->where('subscription.status', 'read_only')->where('subscription.read_only', true));
    $this->actingAs($this->admin)->get(route('billing.index'))->assertOk();
    $this->actingAs($this->admin)->post(route('logout'))->assertRedirect(route('login'));
});

it('shows only a suspension notice to a suspended business', function () {
    updateTestTenant(['suspended_at' => now(), 'suspension_reason' => 'Unpaid balance']);

    $this->actingAs($this->admin)->get(route('dashboard'))->assertForbidden()
        ->assertInertia(fn ($page) => $page->component('auth/suspended')->where('reason', 'Unpaid balance'));
    $this->actingAs($this->admin)->post(route('logout'))->assertRedirect(route('login'));
});
