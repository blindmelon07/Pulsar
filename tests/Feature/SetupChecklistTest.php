<?php

use App\Enums\Role;
use App\Models\Product;
use App\Models\Setting;
use App\Services\CompanySettings;

it('shows admins the steps left, ticked off from real data, with links they may use', function () {
    $admin = userWithRole(Role::Admin);
    Product::factory()->create();
    app(CompanySettings::class)->update(['address' => '12 Rizal St.']);

    $this->actingAs($admin)->get(route('dashboard'))->assertInertia(fn ($page) => $page
        ->where('setup.0.key', 'company')
        ->where('setup.0.done', true)
        ->where('setup.1.done', true)
        ->where('setup.2.key', 'stock')
        ->where('setup.2.done', false)
        ->where('setup.4.key', 'team')
        ->where('setup.4.done', false)
        ->where('setup.4.actions.0.href', route('users.create', absolute: false))
        ->where('setup.5.done', false));
});

it('hides the list from staff and, once dismissed, from everyone', function () {
    $admin = userWithRole(Role::Admin);

    $this->actingAs(userWithRole(Role::Cashier))->get(route('dashboard'))->assertInertia(fn ($page) => $page->where('setup', null));
    $this->actingAs(userWithRole(Role::Cashier))->post(route('setup-checklist.dismiss'))->assertForbidden();

    $this->actingAs($admin)->post(route('setup-checklist.dismiss'))->assertRedirect(route('dashboard'));

    expect(Setting::query()->where('key', 'onboarding.dismissed_at')->exists())->toBeTrue();
    $this->actingAs($admin)->get(route('dashboard'))->assertInertia(fn ($page) => $page->where('setup', null));
});
