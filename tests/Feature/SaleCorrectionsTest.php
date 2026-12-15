<?php

use App\Enums\PaymentMethod;
use App\Enums\RefundMode;
use App\Enums\Role;
use App\Enums\SaleStatus;
use App\Enums\VoidRequestStatus;
use App\Models\Customer;
use App\Models\DateChangeRequest;
use App\Models\Sale;
use App\Models\SaleReturn;
use App\Models\Warehouse;
use App\Services\RegisterSessionService;
use App\Services\SaleService;
use App\Services\StockLedger;

beforeEach(function () {
    $this->warehouse = Warehouse::factory()->create();
    $this->manager = userWithRole(Role::Manager);
    $this->session = openSession($this->manager, $this->warehouse, 1000);
    $this->shirt = stockedProduct($this->warehouse, 10, ['price' => '100.00']);
    $this->jacket = stockedProduct($this->warehouse, 10, ['price' => '250.00']);
    $this->ledger = app(StockLedger::class);
});

/**
 * @param  array<string, mixed>  $data
 */
function sellAsManager(array $data): Sale
{
    $test = test();

    return app(SaleService::class)->create($data, $test->manager, $test->warehouse, $test->session);
}

describe('date change requests', function () {
    it('moves the sale to the approved date, keeping the time and shifting the due date', function () {
        $this->travelTo(now()->setDate(2026, 12, 10)->setTime(9, 30));
        $customer = Customer::factory()->create(['payment_terms_days' => 15, 'credit_limit' => 0]);
        $sale = sellAsManager(['customer_id' => $customer->id, 'items' => [['product_id' => $this->shirt->id, 'quantity' => 1]], 'payments' => []]);
        $cashier = userWithRole(Role::Cashier);

        $this->actingAs($cashier)
            ->post(route('sales.date-change-requests.store', $sale), ['requested_date' => '2026-12-09', 'reason' => 'Rung up the morning after'])
            ->assertSessionHasNoErrors();
        $this->actingAs($cashier)
            ->post(route('sales.date-change-requests.store', $sale), ['requested_date' => '2026-12-08', 'reason' => 'Again'])
            ->assertSessionHasErrors(['requested_date' => 'A date change for this sale is already waiting for approval.']);

        $request = DateChangeRequest::query()->sole();
        $this->actingAs($cashier)->post(route('date-change-requests.approve', $request))->assertForbidden();
        $this->actingAs($this->manager)->post(route('date-change-requests.approve', $request))->assertSessionHasNoErrors();

        $sale->refresh();
        expect($sale->sold_at->toDateTimeString())->toBe('2026-12-09 09:30:00')
            ->and($sale->due_date->toDateString())->toBe('2026-12-24')
            ->and($request->fresh()->status)->toBe(VoidRequestStatus::Approved)
            ->and($request->fresh()->current_sold_at->toDateTimeString())->toBe('2026-12-10 09:30:00');
    });

    it('refuses future dates, and leaves the sale alone when rejected', function () {
        $sale = sellAsManager(['items' => [['product_id' => $this->shirt->id, 'quantity' => 1]], 'payments' => [['method' => 'cash', 'amount' => '100']]]);
        $originalDate = $sale->sold_at->toDateTimeString();

        $this->actingAs($this->manager)
            ->post(route('sales.date-change-requests.store', $sale), ['requested_date' => now()->addDay()->toDateString(), 'reason' => 'Typo'])
            ->assertSessionHasErrors(['requested_date' => 'A sale cannot be moved to a future date.']);

        $this->actingAs($this->manager)
            ->post(route('sales.date-change-requests.store', $sale), ['requested_date' => now()->subDays(3)->toDateString(), 'reason' => 'Typo']);
        $request = DateChangeRequest::query()->sole();

        $this->actingAs($this->manager)->post(route('date-change-requests.reject', $request), ['review_notes' => ''])->assertSessionHasErrors('review_notes');
        $this->actingAs($this->manager)->post(route('date-change-requests.reject', $request), ['review_notes' => 'Date is right'])->assertSessionHasNoErrors();

        expect($sale->fresh()->sold_at->toDateTimeString())->toBe($originalDate)
            ->and($request->fresh()->status)->toBe(VoidRequestStatus::Rejected);
    });
});

describe('closing corrections', function () {
    it('lets a manager recount a closed session and keeps the old count', function () {
        $cashier = userWithRole(Role::Cashier);
        $session = openSession($cashier, Warehouse::factory()->create(), 1000);
        app(RegisterSessionService::class)->close($session, $cashier, ['500' => 1, '100' => 4]);

        $this->actingAs($cashier)
            ->post(route('register-sessions.corrections.store', $session), ['breakdown' => ['1000' => 1], 'reason' => 'Found it'])
            ->assertForbidden();

        $this->actingAs($this->manager)
            ->post(route('register-sessions.corrections.store', $session), ['breakdown' => ['500' => 1, '100' => 5], 'reason' => 'A ₱100 bill was under the tray'])
            ->assertSessionHasNoErrors();

        $session->refresh();
        $correction = $session->corrections()->sole();
        expect($session->counted_cash)->toBe('1000.00')
            ->and($session->variance)->toBe('0.00')
            ->and($session->cash_breakdown['100'])->toBe(5)
            ->and($correction->previous_counted_cash)->toBe('900.00')
            ->and($correction->previous_breakdown['100'])->toBe(4)
            ->and($correction->user_id)->toBe($this->manager->id);
    });

    it('refuses to correct a session that is still open', function () {
        $this->actingAs($this->manager)
            ->post(route('register-sessions.corrections.store', $this->session), ['breakdown' => ['1000' => 1], 'reason' => 'Early'])
            ->assertSessionHasErrors(['session' => 'Close the session before correcting its count.']);
    });
});

describe('exchanges', function () {
    it('swaps items in one step and collects only the difference', function () {
        $sale = sellAsManager(['items' => [['product_id' => $this->shirt->id, 'quantity' => 2]], 'payments' => [['method' => 'cash', 'amount' => '200']]]);
        $item = $sale->items()->sole();

        $this->actingAs($this->manager)
            ->post(route('sales.exchanges.store', $sale), [
                'return_items' => [['sale_item_id' => $item->id, 'quantity' => 2]],
                'items' => [['product_id' => $this->jacket->id, 'quantity' => 1]],
                'payments' => [['method' => 'cash', 'amount' => '50']],
                'refund_mode' => 'cash',
                'reason' => 'Wrong size',
            ])
            ->assertSessionHasNoErrors();

        $return = SaleReturn::query()->sole();
        $newSale = $return->exchangeSale;
        $sale->refresh();

        expect($this->ledger->onHand($this->warehouse, $this->shirt))->toBe('10.000')
            ->and($this->ledger->onHand($this->warehouse, $this->jacket))->toBe('9.000')
            ->and($sale->returned_total)->toBe('200.00')
            ->and($sale->amount_paid)->toBe('0.00')
            ->and($newSale->amount_due)->toBe('250.00')
            ->and($newSale->balance)->toBe('0.00')
            ->and($newSale->payments()->where('method', PaymentMethod::Exchange)->value('amount'))->toBe('200.00')
            ->and($newSale->payments()->where('method', PaymentMethod::Cash)->value('amount'))->toBe('50.00')
            ->and(app(RegisterSessionService::class)->summary($this->session)['expected_cash'])->toBe('1250.00');

        $this->assertDatabaseHas('sale_returns', ['id' => $return->id, 'refund_mode' => 'exchange']);
    });

    it('refunds what is left when the replacement costs less', function () {
        $sale = sellAsManager(['items' => [['product_id' => $this->jacket->id, 'quantity' => 1]], 'payments' => [['method' => 'cash', 'amount' => '250']]]);

        app(SaleService::class)->exchange(
            $sale,
            [['sale_item_id' => $sale->items()->value('id'), 'quantity' => 1]],
            ['items' => [['product_id' => $this->shirt->id, 'quantity' => 1]]],
            RefundMode::GCash,
            'Changed mind',
            $this->manager,
            $this->session,
        );

        $refund = $sale->payments()->where('method', PaymentMethod::GCash)->sole();
        expect($refund->amount)->toBe('-150.00')
            ->and($sale->payments()->where('method', PaymentMethod::Exchange)->value('amount'))->toBe('-100.00')
            ->and($sale->fresh()->balance)->toBe('0.00');
    });

    it('lowers an unpaid balance first, then charges the replacement to the account', function () {
        $customer = Customer::factory()->create(['credit_limit' => 0]);
        $sale = sellAsManager(['customer_id' => $customer->id, 'items' => [['product_id' => $this->shirt->id, 'quantity' => 2]], 'payments' => [['method' => 'cash', 'amount' => '50']]]);

        $return = app(SaleService::class)->exchange(
            $sale,
            [['sale_item_id' => $sale->items()->value('id'), 'quantity' => 2]],
            ['items' => [['product_id' => $this->jacket->id, 'quantity' => 1]]],
            RefundMode::Cash,
            'Upgrade',
            $this->manager,
            $this->session,
        );

        $newSale = $return->exchangeSale;
        expect($sale->fresh()->balance)->toBe('0.00')
            ->and($newSale->customer_id)->toBe($customer->id)
            ->and($newSale->payments()->where('method', PaymentMethod::Exchange)->value('amount'))->toBe('50.00')
            ->and($newSale->balance)->toBe('200.00');
    });

    it('pays exchange credit back in cash when the replacement sale is voided', function () {
        $sale = sellAsManager(['items' => [['product_id' => $this->shirt->id, 'quantity' => 1]], 'payments' => [['method' => 'cash', 'amount' => '100']]]);
        $newSale = app(SaleService::class)->exchange(
            $sale,
            [['sale_item_id' => $sale->items()->value('id'), 'quantity' => 1]],
            ['items' => [['product_id' => $this->shirt->id, 'quantity' => 1]]],
            RefundMode::Cash,
            'Defective',
            $this->manager,
            $this->session,
        )->exchangeSale;

        $service = app(SaleService::class);
        $service->approveVoid($service->requestVoid($newSale, $this->manager, 'Customer wants money back'), $this->manager);

        expect($newSale->fresh()->status)->toBe(SaleStatus::Voided)
            ->and($newSale->payments()->where('method', PaymentMethod::Cash)->value('amount'))->toBe('-100.00')
            ->and($this->ledger->onHand($this->warehouse, $this->shirt))->toBe('10.000');
    });

    it('never accepts exchange credit as a payment someone picks', function () {
        $this->actingAs($this->manager)
            ->post(route('pos.sales.store'), [
                'items' => [['product_id' => $this->shirt->id, 'quantity' => 1]],
                'payments' => [['method' => 'exchange', 'amount' => '100']],
            ])
            ->assertSessionHasErrors('payments.0.method');

        $this->actingAs($this->manager)->get(route('pos.index'))->assertInertia(fn ($page) => $page
            ->where('paymentMethods', fn ($methods) => collect($methods)->pluck('value')->doesntContain('exchange')));
    });

    it('opens the exchange page with what can still come back', function () {
        $sale = sellAsManager(['items' => [['product_id' => $this->shirt->id, 'quantity' => 2, 'discount_type' => 'flat', 'discount_value' => '20']], 'payments' => [['method' => 'cash', 'amount' => '180']]]);

        $this->actingAs($this->manager)->get(route('sales.exchanges.create', $sale))->assertInertia(fn ($page) => $page
            ->component('sales/exchange')
            ->where('items.0.returnable_quantity', 2)
            ->where('items.0.refund_per_unit', '90.00')
            ->where('refundModes', fn ($modes) => collect($modes)->pluck('value')->all() === ['cash', 'gcash', 'bank_transfer']));
        $this->actingAs(userWithRole(Role::Cashier))->get(route('sales.exchanges.create', $sale))->assertForbidden();
    });
});
