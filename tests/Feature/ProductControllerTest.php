<?php

use App\Enums\Role;
use App\Enums\StockMovementType;
use App\Models\Category;
use App\Models\Product;
use App\Models\Unit;
use App\Models\Warehouse;
use App\Services\StockLedger;

/**
 * @return array<string, mixed>
 */
function productPayload(array $overrides = []): array
{
    return [
        'sku' => 'BEV-001',
        'barcode' => '4800000000017',
        'name' => 'Cola 1L',
        'description' => null,
        'category_id' => Category::factory()->create()->id,
        'unit_id' => Unit::factory()->create()->id,
        'cost' => '40.00',
        'price' => '55.00',
        'reorder_level' => '12',
        'is_active' => true,
        'units' => [],
        ...$overrides,
    ];
}

describe('index', function () {
    it('lists products with their total stock and filters by search', function () {
        $warehouse = Warehouse::factory()->create();
        $cola = Product::factory()->create(['name' => 'Cola 1L']);
        Product::factory()->create(['name' => 'Soap Bar']);
        app(StockLedger::class)->record($warehouse, $cola, StockMovementType::OpeningBalance, 7);

        $this->actingAs(userWithRole(Role::Cashier))
            ->get(route('products.index', ['search' => 'cola']))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('products/index')
                ->has('products.data', 1)
                ->where('products.data.0.name', 'Cola 1L')
                ->where('products.data.0.on_hand', 7));
    });

    it('hides inactive products unless asked for them', function () {
        Product::factory()->inactive()->create();
        $user = userWithRole(Role::Manager);

        $this->actingAs($user)->get(route('products.index'))
            ->assertInertia(fn ($page) => $page->has('products.data', 0));
        $this->actingAs($user)->get(route('products.index', ['status' => 'all']))
            ->assertInertia(fn ($page) => $page->has('products.data', 1));
    });
});

describe('store', function () {
    it('creates a product with its alternate selling units', function () {
        $box = Unit::factory()->create();

        $this->actingAs(userWithRole(Role::Manager))
            ->post(route('products.store'), productPayload([
                'units' => [['unit_id' => $box->id, 'conversion_factor' => '24', 'price' => '1250.00', 'barcode' => null]],
            ]))
            ->assertRedirect();

        $product = Product::query()->where('sku', 'BEV-001')->firstOrFail();
        expect($product->name)->toBe('Cola 1L')
            ->and($product->price)->toBe('55.00')
            ->and($product->units)->toHaveCount(1)
            ->and($product->units->first()->conversion_factor)->toBe('24.000');
    });

    it('rejects an alternate unit equal to the base unit', function () {
        $payload = productPayload();
        $payload['units'] = [['unit_id' => $payload['unit_id'], 'conversion_factor' => '1', 'price' => '55.00']];

        $this->actingAs(userWithRole(Role::Manager))
            ->post(route('products.store'), $payload)
            ->assertSessionHasErrors(['units.0.unit_id' => 'An alternate unit cannot be the same as the base unit.']);
    });

    it('rejects a duplicate SKU', function () {
        Product::factory()->create(['sku' => 'BEV-001']);

        $this->actingAs(userWithRole(Role::Manager))
            ->post(route('products.store'), productPayload())
            ->assertSessionHasErrors(['sku' => 'The sku has already been taken.']);
    });

    it('requires the core fields', function () {
        $this->actingAs(userWithRole(Role::Manager))
            ->post(route('products.store'), [])
            ->assertSessionHasErrors(['sku', 'name', 'unit_id', 'cost', 'price', 'reorder_level']);
    });

    it('forbids roles that can only view products', function () {
        $this->actingAs(userWithRole(Role::Cashier))
            ->post(route('products.store'), productPayload())
            ->assertForbidden();

        expect(Product::query()->count())->toBe(0);
    });
});

describe('update', function () {
    it('replaces the alternate units and keeps its own SKU valid', function () {
        $product = Product::factory()->create(['sku' => 'BEV-001']);
        $oldUnit = Unit::factory()->create();
        $newUnit = Unit::factory()->create();
        $product->units()->create(['unit_id' => $oldUnit->id, 'conversion_factor' => 12, 'price' => 600]);

        $this->actingAs(userWithRole(Role::Manager))
            ->put(route('products.update', $product), productPayload([
                'unit_id' => $product->unit_id,
                'price' => '60.00',
                'units' => [['unit_id' => $newUnit->id, 'conversion_factor' => '6', 'price' => '350.00', 'barcode' => null]],
            ]))
            ->assertSessionHasNoErrors();

        $product->refresh();
        expect($product->price)->toBe('60.00')
            ->and($product->units->pluck('unit_id')->all())->toBe([$newUnit->id]);
    });
});

describe('destroy', function () {
    it('refuses to delete a product that still has stock', function () {
        $product = Product::factory()->create();
        app(StockLedger::class)->record(Warehouse::factory()->create(), $product, StockMovementType::OpeningBalance, 1);

        $this->actingAs(userWithRole(Role::Manager))->delete(route('products.destroy', $product));

        expect($product->fresh()->trashed())->toBeFalse();
    });

    it('soft deletes a product without stock', function () {
        $product = Product::factory()->create();

        $this->actingAs(userWithRole(Role::Manager))
            ->delete(route('products.destroy', $product))
            ->assertRedirect(route('products.index'));

        expect($product->fresh()->trashed())->toBeTrue();
    });
});
