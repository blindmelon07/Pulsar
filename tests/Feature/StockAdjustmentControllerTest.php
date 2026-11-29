<?php

use App\Enums\Role;
use App\Enums\StockMovementType;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\Warehouse;
use App\Services\StockLedger;

beforeEach(function () {
    $this->warehouse = Warehouse::factory()->create();
    $this->ledger = app(StockLedger::class);
});

it('renders the adjustment form with current balances', function () {
    $product = Product::factory()->create();
    $this->ledger->record($this->warehouse, $product, StockMovementType::OpeningBalance, 9);

    $this->actingAs(userWithRole(Role::Warehouse))
        ->get(route('stock-adjustments.create'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('stock/adjust')
            ->where("onHand.{$this->warehouse->id}:{$product->id}", 9));
});

it('posts every line to the ledger with the user and reason', function () {
    $user = userWithRole(Role::Warehouse);
    [$soap, $rice] = Product::factory()->count(2)->create();

    $this->actingAs($user)
        ->post(route('stock-adjustments.store'), [
            'warehouse_id' => $this->warehouse->id,
            'type' => 'adjustment_in',
            'notes' => 'Supplier sent extra',
            'items' => [
                ['product_id' => $soap->id, 'quantity' => '5'],
                ['product_id' => $rice->id, 'quantity' => '2.5'],
            ],
        ])
        ->assertRedirect(route('stock-movements.index', ['warehouse' => $this->warehouse->id]));

    expect($this->ledger->onHand($this->warehouse, $soap))->toBe('5.000')
        ->and($this->ledger->onHand($this->warehouse, $rice))->toBe('2.500')
        ->and(StockMovement::query()->where('user_id', $user->id)->where('notes', 'Supplier sent extra')->count())->toBe(2);
});

it('posts nothing when one line would go below zero', function () {
    [$soap, $rice] = Product::factory()->count(2)->create();
    $rice->update(['name' => 'Rice 25kg']);
    $this->ledger->record($this->warehouse, $soap, StockMovementType::OpeningBalance, 10);
    $this->ledger->record($this->warehouse, $rice, StockMovementType::OpeningBalance, 1);

    $this->actingAs(userWithRole(Role::Warehouse))
        ->post(route('stock-adjustments.store'), [
            'warehouse_id' => $this->warehouse->id,
            'type' => 'adjustment_out',
            'notes' => 'Damaged',
            'items' => [
                ['product_id' => $soap->id, 'quantity' => '4'],
                ['product_id' => $rice->id, 'quantity' => '3'],
            ],
        ])
        ->assertSessionHasErrors(['items' => 'Not enough stock for Rice 25kg: 1.000 on hand, 3.000 requested.']);

    expect($this->ledger->onHand($this->warehouse, $soap))->toBe('10.000')
        ->and(StockMovement::query()->count())->toBe(2);
});

it('only accepts the manual adjustment types', function () {
    $product = Product::factory()->create();

    $this->actingAs(userWithRole(Role::Warehouse))
        ->post(route('stock-adjustments.store'), [
            'warehouse_id' => $this->warehouse->id,
            'type' => 'sale',
            'notes' => 'Trying to fake a sale',
            'items' => [['product_id' => $product->id, 'quantity' => '1']],
        ])
        ->assertSessionHasErrors('type');
});

it('rejects an inactive warehouse and a missing reason', function () {
    $inactive = Warehouse::factory()->create(['is_active' => false]);
    $product = Product::factory()->create();

    $this->actingAs(userWithRole(Role::Warehouse))
        ->post(route('stock-adjustments.store'), [
            'warehouse_id' => $inactive->id,
            'type' => 'adjustment_in',
            'notes' => '',
            'items' => [['product_id' => $product->id, 'quantity' => '1']],
        ])
        ->assertSessionHasErrors(['warehouse_id' => 'The selected warehouse is invalid.', 'notes' => 'The reason field is required.']);
});

it('forbids users without the adjust permission', function () {
    $product = Product::factory()->create();

    $this->actingAs(userWithRole(Role::Cashier))
        ->post(route('stock-adjustments.store'), [
            'warehouse_id' => $this->warehouse->id,
            'type' => 'adjustment_in',
            'notes' => 'x',
            'items' => [['product_id' => $product->id, 'quantity' => '1']],
        ])
        ->assertForbidden();
});

it('shows the ledger filtered by warehouse', function () {
    $other = Warehouse::factory()->create();
    $product = Product::factory()->create();
    $this->ledger->record($this->warehouse, $product, StockMovementType::OpeningBalance, 3);
    $this->ledger->record($other, $product, StockMovementType::OpeningBalance, 4);

    $this->actingAs(userWithRole(Role::Agent))
        ->get(route('stock-movements.index', ['warehouse' => $other->id]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('stock/movements')
            ->has('movements.data', 1)
            ->where('movements.data.0.quantity', 4));
});

it('lists low stock only when asked', function () {
    $low = Product::factory()->create(['reorder_level' => 10]);
    $fine = Product::factory()->create(['reorder_level' => 10]);
    $this->ledger->record($this->warehouse, $low, StockMovementType::OpeningBalance, 2);
    $this->ledger->record($this->warehouse, $fine, StockMovementType::OpeningBalance, 50);

    $this->actingAs(userWithRole(Role::Agent))
        ->get(route('stock.index', ['low' => 1]))
        ->assertInertia(fn ($page) => $page
            ->component('stock/index')
            ->has('stocks.data', 1)
            ->where('stocks.data.0.product_id', $low->id));
});
