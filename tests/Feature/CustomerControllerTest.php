<?php

use App\Enums\Role;
use App\Models\Customer;

it('generates a customer code when none is given', function () {
    Customer::factory()->create(['code' => 'C-00002']);

    $this->actingAs(userWithRole(Role::Cashier))
        ->post(route('customers.store'), [
            'name' => 'Sari-sari Store ni Aling Nena',
            'payment_terms_days' => 15,
            'credit_limit' => '20000',
        ])
        ->assertRedirect(route('customers.index'));

    expect(Customer::query()->where('name', 'Sari-sari Store ni Aling Nena')->value('code'))->toBe('C-00003');
});

it('keeps the existing code when an edit leaves it blank', function () {
    $customer = Customer::factory()->create(['code' => 'C-00042']);

    $this->actingAs(userWithRole(Role::Cashier))
        ->put(route('customers.update', $customer), [
            'code' => '',
            'name' => 'Renamed Store',
            'payment_terms_days' => 0,
            'credit_limit' => '0',
            'is_active' => true,
        ])
        ->assertSessionHasNoErrors();

    expect($customer->fresh())
        ->code->toBe('C-00042')
        ->name->toBe('Renamed Store');
});

it('requires latitude and longitude together', function () {
    $this->actingAs(userWithRole(Role::Cashier))
        ->post(route('customers.store'), [
            'name' => 'Pinned Store',
            'payment_terms_days' => 0,
            'credit_limit' => '0',
            'latitude' => '14.5995',
        ])
        ->assertSessionHasErrors(['longitude' => 'The longitude field is required when latitude is present.']);
});

it('searches customers by name, code or phone', function () {
    Customer::factory()->create(['name' => 'Alpha Mart', 'phone' => '09170000001']);
    Customer::factory()->create(['name' => 'Beta Store', 'phone' => '09179999999']);

    $this->actingAs(userWithRole(Role::Agent))
        ->get(route('customers.index', ['search' => '09179999999']))
        ->assertInertia(fn ($page) => $page
            ->component('customers/index')
            ->has('customers.data', 1)
            ->where('customers.data.0.name', 'Beta Store'));
});

it('forbids agents from editing customers', function () {
    $customer = Customer::factory()->create();

    $this->actingAs(userWithRole(Role::Agent))
        ->get(route('customers.edit', $customer))
        ->assertForbidden();
});
