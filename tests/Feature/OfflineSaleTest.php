<?php

use App\Enums\Role;
use App\Models\Sale;
use App\Models\Warehouse;
use App\Services\StockLedger;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->warehouse = Warehouse::factory()->create();
    $this->cashier = userWithRole(Role::Cashier);
    $this->session = openSession($this->cashier, $this->warehouse);
    $this->product = stockedProduct($this->warehouse, 1, ['price' => '100.00', 'barcode' => '4800000000017']);
});

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function offlineSale(array $overrides = []): array
{
    $test = test();

    return [
        'client_uuid' => (string) Str::uuid(),
        'sold_at' => now()->subHour()->toIso8601String(),
        'register_session_id' => $test->session->id,
        'items' => [['product_id' => $test->product->id, 'quantity' => 2]],
        'payments' => [['method' => 'cash', 'amount' => '500']],
        'expected_amount_due' => '200.00',
        ...$overrides,
    ];
}

it('gives the POS a copy of the catalog with prices, barcodes and stock', function () {
    $this->actingAs($this->cashier)
        ->getJson(route('pos.catalog', ['warehouse' => $this->warehouse->id]))
        ->assertOk()
        ->assertJsonPath('products.0.id', $this->product->id)
        ->assertJsonPath('products.0.barcode', '4800000000017')
        ->assertJsonPath('products.0.price', '100.00')
        ->assertJsonPath('products.0.on_hand', 1);
});

it('records an offline sale at its device time, once, even when stock ran out', function () {
    $payload = offlineSale();

    $this->actingAs($this->cashier)->postJson(route('pos.offline-sales.store'), $payload)
        ->assertCreated()
        ->assertJsonPath('status', 'recorded')
        ->assertJsonPath('warnings', []);
    $this->actingAs($this->cashier)->postJson(route('pos.offline-sales.store'), $payload)
        ->assertOk()
        ->assertJsonPath('status', 'duplicate');

    $sale = Sale::query()->sole();
    expect($sale->client_uuid)->toBe($payload['client_uuid'])
        ->and($sale->sold_at->toDateTimeString())->toBe(now()->subHour()->toDateTimeString())
        ->and($sale->register_session_id)->toBe($this->session->id)
        ->and($sale->change_given)->toBe('300.00')
        ->and($sale->payments()->value('paid_at')->toDateTimeString())->toBe($sale->sold_at->toDateTimeString())
        ->and(app(StockLedger::class)->onHand($this->warehouse, $this->product))->toBe('-1.000');
});

it('records a sale whose price changed while offline, with a warning', function () {
    $this->product->update(['price' => '120.00']);

    $this->actingAs($this->cashier)
        ->postJson(route('pos.offline-sales.store'), offlineSale(['payments' => [['method' => 'cash', 'amount' => '200']]]))
        ->assertCreated()
        ->assertJsonPath('sale.balance', '40.00')
        ->assertJsonCount(2, 'warnings');
});

it('refuses sales into someone else\'s session or from the future', function () {
    $otherCashier = userWithRole(Role::Cashier);

    $this->actingAs($otherCashier)->postJson(route('pos.offline-sales.store'), offlineSale())->assertForbidden();
    $this->actingAs($this->cashier)->postJson(route('pos.offline-sales.store'), offlineSale(['sold_at' => now()->addHour()->toIso8601String()]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('sold_at');

    expect(Sale::query()->count())->toBe(0);
});
