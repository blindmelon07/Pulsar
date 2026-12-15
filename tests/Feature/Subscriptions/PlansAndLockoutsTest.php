<?php

use App\Enums\Plan;
use App\Enums\Role;
use App\Models\Category;
use App\Models\Tenant;
use App\Models\Warehouse;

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
