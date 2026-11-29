<?php

use App\Enums\Role;
use App\Enums\StockMovementType;
use App\Enums\WarehouseType;
use App\Models\Category;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\Warehouse;
use App\Services\StockLedger;

it('uncategorizes products when their category is deleted', function () {
    $category = Category::factory()->create();
    $product = Product::factory()->for($category)->create();

    $this->actingAs(userWithRole(Role::Manager))->delete(route('categories.destroy', $category));

    expect($product->fresh()->category_id)->toBeNull();
});

it('refuses to delete a unit that products use', function () {
    $unit = Unit::factory()->create();
    Product::factory()->for($unit)->create();

    $this->actingAs(userWithRole(Role::Manager))->delete(route('units.destroy', $unit));

    expect($unit->fresh())->not->toBeNull();
});

it('rejects a duplicate unit abbreviation', function () {
    Unit::factory()->create(['abbreviation' => 'pc']);

    $this->actingAs(userWithRole(Role::Manager))
        ->post(route('units.store'), ['name' => 'Piece', 'abbreviation' => 'pc'])
        ->assertSessionHasErrors(['abbreviation' => 'The abbreviation has already been taken.']);
});

it('creates a van warehouse', function () {
    $this->actingAs(userWithRole(Role::Manager))
        ->post(route('warehouses.store'), ['code' => 'VAN-07', 'name' => 'Van 07', 'type' => 'van', 'is_active' => true])
        ->assertRedirect(route('warehouses.index'));

    expect(Warehouse::query()->where('code', 'VAN-07')->firstOrFail()->type)->toBe(WarehouseType::Van);
});

it('rejects an unknown warehouse type', function () {
    $this->actingAs(userWithRole(Role::Manager))
        ->post(route('warehouses.store'), ['code' => 'X-1', 'name' => 'X', 'type' => 'boat'])
        ->assertSessionHasErrors('type');
});

it('summarizes stock on the warehouse list', function () {
    $warehouse = Warehouse::factory()->create();
    $ledger = app(StockLedger::class);
    $ledger->record($warehouse, Product::factory()->create(), StockMovementType::OpeningBalance, 5);
    $ledger->record($warehouse, Product::factory()->create(), StockMovementType::OpeningBalance, 7);

    $this->actingAs(userWithRole(Role::Manager))
        ->get(route('warehouses.index'))
        ->assertInertia(fn ($page) => $page
            ->component('warehouses/index')
            ->where('warehouses.0.products_count', 2)
            ->where('warehouses.0.total_quantity', 12));
});

it('generates a supplier code when none is given', function () {
    $this->actingAs(userWithRole(Role::Manager))
        ->post(route('suppliers.store'), ['name' => 'Acme Distributors', 'payment_terms_days' => 30])
        ->assertRedirect(route('suppliers.index'));

    expect(Supplier::query()->firstOrFail()->code)->toBe('S-00001');
});

it('renders the dashboard with stock value at cost', function () {
    $warehouse = Warehouse::factory()->create();
    $product = Product::factory()->create(['cost' => '10.00']);
    app(StockLedger::class)->record($warehouse, $product, StockMovementType::OpeningBalance, 3);

    $this->actingAs(userWithRole(Role::Cashier))
        ->get(route('dashboard'))
        ->assertInertia(fn ($page) => $page
            ->component('dashboard')
            ->where('stats.stockValue', 30));
});
