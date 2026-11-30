<?php

use App\Enums\PaymentMethod;
use App\Enums\PurchaseOrderStatus;
use App\Enums\Role;
use App\Enums\StockMovementType;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\PurchaseOrder;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\SupplierProductPrice;
use App\Models\Warehouse;
use App\Services\PurchaseService;
use App\Services\StockLedger;

beforeEach(function () {
    $this->warehouse = Warehouse::factory()->create();
    $this->supplier = Supplier::factory()->create(['payment_terms_days' => 30]);
    $this->product = Product::factory()->create(['cost' => '40.00']);
    $this->case = ProductUnit::factory()->create(['product_id' => $this->product->id, 'conversion_factor' => 24, 'price' => '1500']);
    $this->manager = userWithRole(Role::Manager);
    $this->service = app(PurchaseService::class);
});

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function purchasePayload(int $supplierId, int $warehouseId, int $productId, ?int $unitId, array $overrides = []): array
{
    return [
        'supplier_id' => $supplierId,
        'warehouse_id' => $warehouseId,
        'order_date' => '2026-11-20',
        'shipping_fee' => '250',
        'items' => [['product_id' => $productId, 'product_unit_id' => $unitId, 'quantity' => '10', 'unit_cost' => '960']],
        ...$overrides,
    ];
}

function placedOrder(): PurchaseOrder
{
    $test = test();
    $order = $test->service->save(null, [
        'supplier_id' => $test->supplier->id,
        'warehouse_id' => $test->warehouse->id,
        'order_date' => '2026-11-20',
        'expected_date' => null,
        'shipping_fee' => '250',
        'notes' => null,
        'items' => [['product_id' => $test->product->id, 'product_unit_id' => $test->case->id, 'quantity' => '10', 'unit_cost' => '960']],
    ], $test->manager);

    return $test->service->place($order);
}

it('saves a draft purchase order with totals', function () {
    $this->actingAs($this->manager)
        ->post(route('purchase-orders.store'), purchasePayload($this->supplier->id, $this->warehouse->id, $this->product->id, $this->case->id))
        ->assertSessionHasNoErrors();

    $order = PurchaseOrder::query()->sole();
    expect($order->number)->toBe('PO-000001')
        ->and($order->status)->toBe(PurchaseOrderStatus::Draft)
        ->and($order->subtotal)->toBe('9600.00')
        ->and($order->total)->toBe('9850.00')
        ->and($order->items()->sole()->unit_name)->toBe($this->case->unit->abbreviation);
});

it('places a draft and then stops it from being edited', function () {
    $order = placedOrder();

    $this->actingAs($this->manager)
        ->put(route('purchase-orders.update', $order), purchasePayload($this->supplier->id, $this->warehouse->id, $this->product->id, null))
        ->assertSessionHasErrors(['order' => 'Only draft purchase orders can be edited.']);
});

it('receives partially: stock in base units, cost per piece, payable with shipping, supplier price remembered', function () {
    $this->travelTo('2026-11-25 10:00:00');
    $order = placedOrder();
    $item = $order->items()->sole();

    $this->actingAs(userWithRole(Role::Warehouse))
        ->post(route('purchase-orders.receipts.store', $order), [
            'received_date' => '2026-11-25',
            'supplier_invoice_number' => 'SI-88812',
            'items' => [['purchase_order_item_id' => $item->id, 'quantity' => '4', 'unit_cost' => '984']],
        ])
        ->assertSessionHasNoErrors();

    $order->refresh();
    expect(app(StockLedger::class)->onHand($this->warehouse, $this->product))->toBe('96.000')
        ->and(StockMovement::query()->where('type', 'purchase_receipt')->value('unit_cost'))->toBe('41.00')
        ->and($this->product->fresh()->cost)->toBe('41.00')
        ->and($order->status)->toBe(PurchaseOrderStatus::PartiallyReceived)
        ->and($order->received_total)->toBe('4186.00')
        ->and($order->balance)->toBe('4186.00')
        ->and($order->due_date->toDateString())->toBe('2026-12-25')
        ->and($order->receipts()->sole()->supplier_invoice_number)->toBe('SI-88812')
        ->and(SupplierProductPrice::query()->sole()->unit_cost)->toBe('984.00');
});

it('costs products at the last purchase price, not an average with stock already on hand', function () {
    app(StockLedger::class)->record($this->warehouse, $this->product, StockMovementType::OpeningBalance, 100);
    $order = placedOrder();
    $item = $order->items()->sole();

    // 100 pcs on hand at 40; one case of 24 arrives at 1200 (50 a piece). A weighted average would give 41.94.
    $this->service->receive($order, ['received_date' => now()->toDateString(), 'supplier_invoice_number' => null, 'supplier_invoice_date' => null, 'notes' => null, 'items' => [['purchase_order_item_id' => $item->id, 'quantity' => '1', 'unit_cost' => '1200']]], $this->manager);

    expect($this->product->fresh()->cost)->toBe('50.00');
});

it('charges shipping only on the first receipt and completes when everything arrives', function () {
    $order = placedOrder();
    $item = $order->items()->sole();
    $user = userWithRole(Role::Warehouse);

    $this->service->receive($order, ['received_date' => now()->toDateString(), 'supplier_invoice_number' => null, 'supplier_invoice_date' => null, 'notes' => null, 'items' => [['purchase_order_item_id' => $item->id, 'quantity' => '6', 'unit_cost' => '960']]], $user);
    $second = $this->service->receive($order->fresh(), ['received_date' => now()->toDateString(), 'supplier_invoice_number' => null, 'supplier_invoice_date' => null, 'notes' => null, 'items' => [['purchase_order_item_id' => $item->id, 'quantity' => '4', 'unit_cost' => '960']]], $user);

    $order->refresh();
    expect($second->shipping_fee)->toBe('0.00')
        ->and($order->status)->toBe(PurchaseOrderStatus::Received)
        ->and($order->received_total)->toBe('9850.00');
});

it('refuses to receive more than is still expected', function () {
    $order = placedOrder();

    $this->actingAs($this->manager)
        ->post(route('purchase-orders.receipts.store', $order), [
            'received_date' => now()->toDateString(),
            'items' => [['purchase_order_item_id' => $order->items()->value('id'), 'quantity' => '11', 'unit_cost' => '960']],
        ])
        ->assertSessionHasErrors(['items.0.quantity']);

    expect(app(StockLedger::class)->onHand($this->warehouse, $this->product))->toBe('0.000');
});

it('will not receive against a draft', function () {
    $order = $this->service->save(null, [
        'supplier_id' => $this->supplier->id, 'warehouse_id' => $this->warehouse->id, 'order_date' => '2026-11-20', 'expected_date' => null,
        'shipping_fee' => null, 'notes' => null,
        'items' => [['product_id' => $this->product->id, 'product_unit_id' => null, 'quantity' => '5', 'unit_cost' => '40']],
    ], $this->manager);

    $this->actingAs($this->manager)
        ->post(route('purchase-orders.receipts.store', $order), [
            'received_date' => now()->toDateString(),
            'items' => [['purchase_order_item_id' => $order->items()->value('id'), 'quantity' => '1', 'unit_cost' => '40']],
        ])
        ->assertSessionHasErrors('order');
});

it('records supplier payments, allowing an advance up to the order total', function () {
    $order = placedOrder();

    $this->actingAs($this->manager)
        ->post(route('purchase-orders.payments.store', $order), ['method' => 'bank_transfer', 'amount' => '5000', 'reference' => 'BPI-1', 'paid_date' => now()->toDateString()])
        ->assertSessionHasNoErrors();

    $order->refresh();
    expect($order->amount_paid)->toBe('5000.00')
        ->and($order->balance)->toBe('-5000.00');

    $this->actingAs($this->manager)
        ->post(route('purchase-orders.payments.store', $order), ['method' => 'cash', 'amount' => '5000', 'paid_date' => now()->toDateString()])
        ->assertSessionHasErrors(['amount' => 'The payment must be more than zero and at most 4850.00.']);
});

it('cancels an order only while nothing was received or paid', function () {
    $order = placedOrder();
    $this->service->recordPayment($order, PaymentMethod::Cash, 100, null, now()->toDateString(), null, $this->manager);

    $this->actingAs($this->manager)
        ->post(route('purchase-orders.cancel', $order))
        ->assertSessionHasErrors(['order' => 'A purchase order with receipts or payments cannot be cancelled.']);

    $fresh = placedOrder();
    $this->actingAs($this->manager)->post(route('purchase-orders.cancel', $fresh))->assertSessionHasNoErrors();
    expect($fresh->fresh()->status)->toBe(PurchaseOrderStatus::Cancelled);
});

it('lets warehouse staff receive but not create or pay', function () {
    $warehouseUser = userWithRole(Role::Warehouse);
    $order = placedOrder();

    $this->actingAs($warehouseUser)->get(route('purchase-orders.receipts.create', $order))->assertOk();
    $this->actingAs($warehouseUser)->get(route('purchase-orders.create'))->assertForbidden();
    $this->actingAs($warehouseUser)
        ->post(route('purchase-orders.payments.store', $order), ['method' => 'cash', 'amount' => '1', 'paid_date' => now()->toDateString()])
        ->assertForbidden();
});

it('suggests the supplier\'s last cost for a product', function () {
    $order = placedOrder();
    $this->service->receive($order, ['received_date' => now()->toDateString(), 'supplier_invoice_number' => null, 'supplier_invoice_date' => null, 'notes' => null, 'items' => [['purchase_order_item_id' => $order->items()->value('id'), 'quantity' => '1', 'unit_cost' => '999']]], $this->manager);

    $this->actingAs($this->manager)
        ->getJson(route('lookup.purchase-products', ['search' => $this->product->sku, 'supplier' => $this->supplier->id]))
        ->assertJsonPath('0.last_costs.0.unit_cost', '999.00')
        ->assertJsonPath('0.last_costs.0.product_unit_id', $this->case->id);
});

it('renders the purchase order pages', function () {
    $order = placedOrder();

    $this->actingAs($this->manager)->get(route('purchase-orders.index'))->assertInertia(fn ($page) => $page->component('purchase-orders/index')->has('orders.data', 1));
    $this->actingAs($this->manager)->get(route('purchase-orders.show', $order))->assertInertia(fn ($page) => $page->component('purchase-orders/show')->where('can.receive', true));
    $this->actingAs($this->manager)->get(route('purchase-orders.create'))->assertInertia(fn ($page) => $page->component('purchase-orders/form'));
});
