<?php

use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\Role;
use App\Models\Customer;
use App\Models\Payment;
use App\Models\Sale;
use App\Models\Warehouse;
use App\Services\StockLedger;

beforeEach(function () {
    $this->warehouse = Warehouse::factory()->create();
    $this->cashier = userWithRole(Role::Cashier);
    $this->session = openSession($this->cashier, $this->warehouse);
    $this->product = stockedProduct($this->warehouse, 50);
});

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function posPayload(int $productId, array $overrides = []): array
{
    return [
        'items' => [['product_id' => $productId, 'quantity' => 2]],
        'payments' => [['method' => 'cash', 'amount' => '500']],
        ...$overrides,
    ];
}

it('sells for cash, gives change and takes stock from the register warehouse', function () {
    $this->actingAs($this->cashier)
        ->post(route('pos.sales.store'), posPayload($this->product->id))
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    $sale = Sale::query()->firstOrFail();
    expect($sale->number)->toBe('SI-000001')
        ->and($sale->amount_due)->toBe('200.00')
        ->and($sale->amount_paid)->toBe('200.00')
        ->and($sale->cash_tendered)->toBe('500.00')
        ->and($sale->change_given)->toBe('300.00')
        ->and($sale->balance)->toBe('0.00')
        ->and($sale->payment_status)->toBe(PaymentStatus::Paid)
        ->and($sale->register_session_id)->toBe($this->session->id)
        ->and(app(StockLedger::class)->onHand($this->warehouse, $this->product))->toBe('48.000');

    $payment = Payment::query()->sole();
    expect($payment->method)->toBe(PaymentMethod::Cash)
        ->and($payment->amount)->toBe('200.00')
        ->and($payment->register_session_id)->toBe($this->session->id);
});

it('numbers sales sequentially', function () {
    $this->actingAs($this->cashier)->post(route('pos.sales.store'), posPayload($this->product->id));
    $this->actingAs($this->cashier)->post(route('pos.sales.store'), posPayload($this->product->id));

    expect(Sale::query()->orderBy('id')->pluck('number')->all())->toBe(['SI-000001', 'SI-000002']);
});

it('splits payment between GCash and cash', function () {
    $this->actingAs($this->cashier)
        ->post(route('pos.sales.store'), posPayload($this->product->id, [
            'payments' => [
                ['method' => 'gcash', 'amount' => '150', 'reference' => 'GC-1234'],
                ['method' => 'cash', 'amount' => '100'],
            ],
        ]))
        ->assertSessionHasNoErrors();

    $sale = Sale::query()->firstOrFail();
    expect($sale->change_given)->toBe('50.00')
        ->and($sale->payments()->where('method', 'gcash')->value('amount'))->toBe('150.00')
        ->and($sale->payments()->where('method', 'cash')->value('amount'))->toBe('50.00');
});

it('requires a reference for non-cash payments', function () {
    $this->actingAs($this->cashier)
        ->post(route('pos.sales.store'), posPayload($this->product->id, ['payments' => [['method' => 'gcash', 'amount' => '200']]]))
        ->assertSessionHasErrors(['payments.0.reference' => 'Enter the GCash reference.']);
});

it('refuses non-cash payments above the amount due', function () {
    $this->actingAs($this->cashier)
        ->post(route('pos.sales.store'), posPayload($this->product->id, ['payments' => [['method' => 'card', 'amount' => '250', 'reference' => 'X1']]]))
        ->assertSessionHasErrors(['payments' => 'Non-cash payments are more than the amount due. Only cash can be given change.']);

    expect(Sale::query()->count())->toBe(0);
});

it('refuses to leave a balance on a walk-in sale', function () {
    $this->actingAs($this->cashier)
        ->post(route('pos.sales.store'), posPayload($this->product->id, ['payments' => [['method' => 'cash', 'amount' => '50']]]))
        ->assertSessionHasErrors(['payments' => 'Walk-in sales must be paid in full. Choose a customer to charge the balance to their account.']);

    expect(app(StockLedger::class)->onHand($this->warehouse, $this->product))->toBe('50.000');
});

it('charges the unpaid balance to a customer with a due date from their terms', function () {
    $this->travelTo(now()->setDate(2026, 12, 1));
    $customer = Customer::factory()->create(['payment_terms_days' => 30, 'credit_limit' => 0]);

    $this->actingAs($this->cashier)
        ->post(route('pos.sales.store'), posPayload($this->product->id, [
            'customer_id' => $customer->id,
            'payments' => [['method' => 'cash', 'amount' => '50']],
        ]))
        ->assertSessionHasNoErrors();

    $sale = Sale::query()->firstOrFail();
    expect($sale->balance)->toBe('150.00')
        ->and($sale->payment_status)->toBe(PaymentStatus::Partial)
        ->and($sale->due_date->toDateString())->toBe('2026-12-31');
});

it('blocks a charge that would exceed the customer credit limit', function () {
    $customer = Customer::factory()->create(['name' => 'Tindahan ni Mang Ben', 'credit_limit' => '100.00']);

    $this->actingAs($this->cashier)
        ->post(route('pos.sales.store'), posPayload($this->product->id, ['customer_id' => $customer->id, 'payments' => []]))
        ->assertSessionHasErrors(['customer_id' => 'Tindahan ni Mang Ben would go over their credit limit of 100.00 (current balance 0.00).']);
});

it('requires manager approval for a discount above the cashier limit', function () {
    config(['pulsar.pos.max_discount_percent' => 10]);

    $this->actingAs($this->cashier)
        ->post(route('pos.sales.store'), posPayload($this->product->id, ['order_discount_type' => 'percent', 'order_discount_value' => '20']))
        ->assertSessionHasErrors(['override' => 'Discounts above 10% need approval from a manager. Enter their email and password.']);

    expect(Sale::query()->count())->toBe(0);
});

it('accepts the discount with a manager override and records who approved it', function () {
    config(['pulsar.pos.max_discount_percent' => 10]);
    $manager = userWithRole(Role::Manager);

    $this->actingAs($this->cashier)
        ->post(route('pos.sales.store'), posPayload($this->product->id, [
            'order_discount_type' => 'percent',
            'order_discount_value' => '20',
            'override' => ['email' => $manager->email, 'password' => 'password'],
        ]))
        ->assertSessionHasNoErrors();

    $sale = Sale::query()->firstOrFail();
    expect($sale->discount_approved_by)->toBe($manager->id)
        ->and($sale->amount_due)->toBe('160.00');
});

it('rejects an override from someone without the override permission', function () {
    config(['pulsar.pos.max_discount_percent' => 10]);
    $otherCashier = userWithRole(Role::Cashier);

    $this->actingAs($this->cashier)
        ->post(route('pos.sales.store'), posPayload($this->product->id, [
            'order_discount_type' => 'percent',
            'order_discount_value' => '20',
            'override' => ['email' => $otherCashier->email, 'password' => 'password'],
        ]))
        ->assertSessionHasErrors('override');
});

it('rolls back the whole sale when an item is out of stock', function () {
    $scarce = stockedProduct($this->warehouse, 1, ['name' => 'Rare Item']);

    $this->actingAs($this->cashier)
        ->post(route('pos.sales.store'), [
            'items' => [['product_id' => $this->product->id, 'quantity' => 1], ['product_id' => $scarce->id, 'quantity' => 2]],
            'payments' => [['method' => 'cash', 'amount' => '1000']],
        ])
        ->assertSessionHasErrors(['items.1.quantity' => 'Not enough stock for Rare Item: 1.000 on hand, 2.000 requested.']);

    expect(Sale::query()->count())->toBe(0)
        ->and(app(StockLedger::class)->onHand($this->warehouse, $this->product))->toBe('50.000');
});

it('will not sell without an open register session', function () {
    $noSession = userWithRole(Role::Cashier);

    $this->actingAs($noSession)->post(route('pos.sales.store'), posPayload($this->product->id));

    expect(Sale::query()->count())->toBe(0);
});

it('shows the open-register screen when the cashier has no session', function () {
    $this->actingAs(userWithRole(Role::Cashier))
        ->get(route('pos.index'))
        ->assertInertia(fn ($page) => $page->component('pos/index')->where('session', null)->has('registers', 0));
});

it('forbids the POS to users without pos.use', function () {
    $this->actingAs(userWithRole(Role::Warehouse))->get(route('pos.index'))->assertForbidden();
});

it('finds products by exact barcode with on-hand stock in the warehouse', function () {
    $this->product->update(['barcode' => '4800000000123']);

    $this->actingAs($this->cashier)
        ->getJson(route('lookup.products', ['search' => '4800000000123', 'warehouse' => $this->warehouse->id]))
        ->assertOk()
        ->assertJsonPath('0.id', $this->product->id)
        ->assertJsonPath('0.exact_match', true)
        ->assertJsonPath('0.on_hand', 50);
});
