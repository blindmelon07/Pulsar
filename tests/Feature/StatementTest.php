<?php

use App\Enums\PaymentMethod;
use App\Enums\RefundMode;
use App\Enums\Role;
use App\Models\Customer;
use App\Models\Supplier;
use App\Models\Warehouse;
use App\Services\PurchaseService;
use App\Services\SaleService;
use App\Services\StatementService;
use Carbon\CarbonImmutable;

beforeEach(function () {
    $this->warehouse = Warehouse::factory()->create();
    $this->cashier = userWithRole(Role::Cashier);
    $this->session = openSession($this->cashier, $this->warehouse);
    $this->product = stockedProduct($this->warehouse, 100);
    $this->customer = Customer::factory()->create(['credit_limit' => 0, 'payment_terms_days' => 30]);
    $this->sales = app(SaleService::class);
});

function chargeSale(int $quantity, int $paid = 0)
{
    $test = test();

    return $test->sales->create([
        'customer_id' => $test->customer->id,
        'items' => [['product_id' => $test->product->id, 'quantity' => $quantity]],
        'payments' => $paid > 0 ? [['method' => 'cash', 'amount' => $paid]] : [],
    ], $test->cashier, $test->warehouse, $test->session);
}

it('builds a customer statement with opening balance, charges, credits and running balance', function () {
    $this->travelTo('2026-10-15 09:00:00');
    chargeSale(5); // 500 owed before the period

    $this->travelTo('2026-11-03 09:00:00');
    $sale = chargeSale(3, 100); // +300, -100
    $this->travelTo('2026-11-10 09:00:00');
    $this->sales->recordPayment($sale, PaymentMethod::GCash, 100, 'G-1', $this->cashier, null); // -100, leaving 100 owed
    $this->travelTo('2026-11-12 09:00:00');
    $this->sales->processReturn($sale->fresh(), [['sale_item_id' => $sale->items()->value('id'), 'quantity' => 1]], RefundMode::Credit, 'Damaged', $this->cashier, null); // -100

    $statement = app(StatementService::class)->forCustomer($this->customer, CarbonImmutable::parse('2026-11-01'), CarbonImmutable::parse('2026-11-30'));

    expect($statement['opening_balance'])->toBe('500.00')
        ->and(array_column($statement['lines'], 'type'))->toBe(['Sale', 'Payment', 'Payment', 'Return'])
        ->and($statement['total_charges'])->toBe('300.00')
        ->and($statement['total_credits'])->toBe('300.00')
        ->and($statement['closing_balance'])->toBe('500.00')
        ->and(end($statement['lines'])['balance'])->toBe('500.00');
});

it('leaves voided sales off the statement', function () {
    $sale = chargeSale(2, 50);
    $this->sales->approveVoid($this->sales->requestVoid($sale, $this->cashier, 'Mistake'), userWithRole(Role::Manager));

    $statement = app(StatementService::class)->forCustomer($this->customer, CarbonImmutable::now()->subDay(), CarbonImmutable::now());

    expect($statement['lines'])->toBe([])
        ->and($statement['closing_balance'])->toBe('0.00');
});

it('ages unpaid balances by days past due', function () {
    $this->travelTo('2026-08-01 09:00:00');
    chargeSale(1); // due Aug 31 → 91 days late on Nov 30
    $this->travelTo('2026-10-20 09:00:00');
    chargeSale(2); // due Nov 19 → 11 days late
    $this->travelTo('2026-11-25 09:00:00');
    chargeSale(3); // due Dec 25 → current

    $aging = app(StatementService::class)->customerAging($this->customer, CarbonImmutable::parse('2026-11-30'));

    expect($aging['current'])->toBe('300.00')
        ->and($aging['days_1_30'])->toBe('200.00')
        ->and($aging['over_90'])->toBe('100.00')
        ->and($aging['total'])->toBe('600.00');
});

it('builds a supplier statement from receipts and payments', function () {
    $manager = userWithRole(Role::Manager);
    $supplier = Supplier::factory()->create();
    $purchases = app(PurchaseService::class);
    $order = $purchases->place($purchases->save(null, [
        'supplier_id' => $supplier->id, 'warehouse_id' => $this->warehouse->id, 'order_date' => now()->toDateString(), 'expected_date' => null,
        'shipping_fee' => '100', 'notes' => null,
        'items' => [['product_id' => $this->product->id, 'product_unit_id' => null, 'quantity' => '10', 'unit_cost' => '50']],
    ], $manager));
    $purchases->receive($order, ['received_date' => now()->toDateString(), 'supplier_invoice_number' => 'SI-9', 'supplier_invoice_date' => null, 'notes' => null, 'items' => [['purchase_order_item_id' => $order->items()->value('id'), 'quantity' => '10', 'unit_cost' => '50']]], $manager);
    $purchases->recordPayment($order->fresh(), PaymentMethod::Cheque, 400, 'CHK-100', now()->toDateString(), null, $manager);

    $this->actingAs($manager)
        ->get(route('suppliers.statement', $supplier))
        ->assertInertia(fn ($page) => $page
            ->component('statements/show')
            ->where('party.kind', 'supplier')
            ->where('statement.total_charges', '600.00')
            ->where('statement.total_credits', '400.00')
            ->where('statement.closing_balance', '200.00'));
});

it('lets agents see customer statements but not cashiers', function () {
    $this->actingAs(userWithRole(Role::Agent))->get(route('customers.statement', $this->customer))->assertOk();
    $this->actingAs($this->cashier)->get(route('customers.statement', $this->customer))->assertForbidden();
});
