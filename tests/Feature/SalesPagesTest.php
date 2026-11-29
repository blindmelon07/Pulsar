<?php

use App\Enums\Role;
use App\Models\Customer;
use App\Models\Warehouse;
use App\Services\QuotationService;

it('renders every sales page for a manager', function (string $routeName, string $component) {
    $this->actingAs(userWithRole(Role::Manager))
        ->get(route($routeName))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component($component));
})->with([
    ['sales.index', 'sales/index'],
    ['quotations.index', 'quotations/index'],
    ['quotations.create', 'quotations/form'],
    ['void-requests.index', 'void-requests/index'],
    ['register-sessions.index', 'register-sessions/index'],
    ['registers.index', 'registers/index'],
]);

it('renders a quotation and its edit form', function () {
    $warehouse = Warehouse::factory()->create();
    $agent = userWithRole(Role::Agent);
    $quotation = app(QuotationService::class)->save(null, [
        'customer_id' => Customer::factory()->create()->id,
        'items' => [['product_id' => stockedProduct($warehouse)->id, 'quantity' => 2]],
    ], $agent);

    $this->actingAs($agent)
        ->get(route('quotations.show', $quotation))
        ->assertInertia(fn ($page) => $page->component('quotations/show')->where('can.edit', true)->where('can.approve', false));

    $this->actingAs($agent)
        ->get(route('quotations.edit', $quotation))
        ->assertInertia(fn ($page) => $page->component('quotations/form')->has('quotation.items.0.product.units'));
});

it('only shows a cashier their own register sessions', function () {
    $warehouse = Warehouse::factory()->create();
    $cashier = userWithRole(Role::Cashier);
    openSession($cashier, $warehouse);
    openSession(userWithRole(Role::Cashier), $warehouse);

    $this->actingAs($cashier)
        ->get(route('register-sessions.index'))
        ->assertInertia(fn ($page) => $page->has('sessions.data', 1));
});
