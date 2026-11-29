<?php

use App\Enums\PaymentStatus;
use App\Enums\RefundMode;
use App\Enums\Role;
use App\Enums\SaleStatus;
use App\Enums\VoidRequestStatus;
use App\Models\Customer;
use App\Models\Sale;
use App\Models\VoidRequest;
use App\Models\Warehouse;
use App\Services\RegisterSessionService;
use App\Services\SaleService;
use App\Services\StockLedger;

beforeEach(function () {
    $this->warehouse = Warehouse::factory()->create();
    $this->cashier = userWithRole(Role::Cashier);
    $this->session = openSession($this->cashier, $this->warehouse);
    $this->product = stockedProduct($this->warehouse, 20);
    $this->ledger = app(StockLedger::class);
});

/**
 * @param  array<string, mixed>  $data
 */
function ringUp(array $data): Sale
{
    $test = test();

    return app(SaleService::class)->create($data, $test->cashier, $test->warehouse, $test->session);
}

describe('payments on balance', function () {
    it('records a later payment and settles the balance', function () {
        $customer = Customer::factory()->create(['credit_limit' => 0]);
        $sale = ringUp(['customer_id' => $customer->id, 'items' => [['product_id' => $this->product->id, 'quantity' => 3]], 'payments' => []]);

        $this->actingAs($this->cashier)
            ->post(route('sales.payments.store', $sale), ['method' => 'bank_transfer', 'amount' => '300', 'reference' => 'BDO-778'])
            ->assertSessionHasNoErrors();

        $sale->refresh();
        expect($sale->balance)->toBe('0.00')
            ->and($sale->payment_status)->toBe(PaymentStatus::Paid);
    });

    it('rejects a payment larger than the balance', function () {
        $customer = Customer::factory()->create(['credit_limit' => 0]);
        $sale = ringUp(['customer_id' => $customer->id, 'items' => [['product_id' => $this->product->id, 'quantity' => 1]], 'payments' => []]);

        $this->actingAs($this->cashier)
            ->post(route('sales.payments.store', $sale), ['method' => 'cash', 'amount' => '150'])
            ->assertSessionHasErrors(['amount' => 'The amount is more than the balance of 100.00.']);
    });
});

describe('returns', function () {
    it('restocks returned items and refunds cash through the register', function () {
        $manager = userWithRole(Role::Manager);
        $managerSession = openSession($manager, $this->warehouse);
        $sale = ringUp(['items' => [['product_id' => $this->product->id, 'quantity' => 4]], 'payments' => [['method' => 'cash', 'amount' => '400']]]);
        $item = $sale->items()->sole();

        $this->actingAs($manager)
            ->post(route('sales.returns.store', $sale), [
                'refund_mode' => 'cash',
                'reason' => 'Dented cans',
                'items' => [['sale_item_id' => $item->id, 'quantity' => 1]],
            ])
            ->assertSessionHasNoErrors();

        $sale->refresh();
        expect($this->ledger->onHand($this->warehouse, $this->product))->toBe('17.000')
            ->and($sale->returned_total)->toBe('100.00')
            ->and($sale->amount_paid)->toBe('300.00')
            ->and($sale->balance)->toBe('0.00')
            ->and($item->fresh()->returned_quantity)->toBe('1.000')
            ->and($sale->payments()->where('amount', '<', 0)->value('register_session_id'))->toBe($managerSession->id)
            ->and(app(RegisterSessionService::class)->summary($managerSession)['cash_refunds'])->toBe('100.00');
    });

    it('refunds at the price paid after line and order discounts', function () {
        $sale = ringUp([
            'items' => [['product_id' => $this->product->id, 'quantity' => 4, 'discount_type' => 'percent', 'discount_value' => '5']],
            'order_discount_type' => 'flat',
            'order_discount_value' => '19',
            'payments' => [['method' => 'cash', 'amount' => '1000']],
        ]);
        // 400 gross, 20 line discount → 380, 19 order discount → 361 paid; one unit is worth 95 × (361/380) = 90.25
        $return = app(SaleService::class)->processReturn($sale, [['sale_item_id' => $sale->items()->value('id'), 'quantity' => 1]], RefundMode::Cash, 'Changed mind', $this->cashier, $this->session);

        expect($return->total)->toBe('90.25');
    });

    it('credits a return against the unpaid balance', function () {
        $customer = Customer::factory()->create(['credit_limit' => 0]);
        $sale = ringUp(['customer_id' => $customer->id, 'items' => [['product_id' => $this->product->id, 'quantity' => 5]], 'payments' => []]);

        $this->actingAs(userWithRole(Role::Manager))
            ->post(route('sales.returns.store', $sale), [
                'refund_mode' => 'credit',
                'reason' => 'Over-delivered',
                'items' => [['sale_item_id' => $sale->items()->value('id'), 'quantity' => 2]],
            ])
            ->assertSessionHasNoErrors();

        $sale->refresh();
        expect($sale->balance)->toBe('300.00')
            ->and($sale->payments()->count())->toBe(0);
    });

    it('refuses to return more than was sold', function () {
        $sale = ringUp(['items' => [['product_id' => $this->product->id, 'quantity' => 2]], 'payments' => [['method' => 'cash', 'amount' => '200']]]);

        $this->actingAs(userWithRole(Role::Manager))
            ->post(route('sales.returns.store', $sale), [
                'refund_mode' => 'cash',
                'reason' => 'x',
                'items' => [['sale_item_id' => $sale->items()->value('id'), 'quantity' => 3]],
            ])
            ->assertSessionHasErrors(['items.0.quantity']);

        expect($this->ledger->onHand($this->warehouse, $this->product))->toBe('18.000');
    });

    it('refuses a credit refund on a fully paid sale', function () {
        $sale = ringUp(['items' => [['product_id' => $this->product->id, 'quantity' => 1]], 'payments' => [['method' => 'cash', 'amount' => '100']]]);

        $this->actingAs(userWithRole(Role::Manager))
            ->post(route('sales.returns.store', $sale), [
                'refund_mode' => 'credit',
                'reason' => 'x',
                'items' => [['sale_item_id' => $sale->items()->value('id'), 'quantity' => 1]],
            ])
            ->assertSessionHasErrors(['refund_mode' => 'Credit can only be used up to the unpaid balance. Refund the rest in cash or another method.']);
    });

    it('forbids cashiers from processing returns', function () {
        $sale = ringUp(['items' => [['product_id' => $this->product->id, 'quantity' => 1]], 'payments' => [['method' => 'cash', 'amount' => '100']]]);

        $this->actingAs($this->cashier)
            ->post(route('sales.returns.store', $sale), ['refund_mode' => 'cash', 'reason' => 'x', 'items' => [['sale_item_id' => 1, 'quantity' => 1]]])
            ->assertForbidden();
    });
});

describe('voids', function () {
    it('lets a cashier request a void, once', function () {
        $sale = ringUp(['items' => [['product_id' => $this->product->id, 'quantity' => 1]], 'payments' => [['method' => 'cash', 'amount' => '100']]]);

        $this->actingAs($this->cashier)->post(route('sales.void-requests.store', $sale), ['reason' => 'Wrong item scanned'])->assertSessionHasNoErrors();
        $this->actingAs($this->cashier)
            ->post(route('sales.void-requests.store', $sale), ['reason' => 'Again'])
            ->assertSessionHasErrors(['reason' => 'A void request for this sale is already waiting for approval.']);

        expect(VoidRequest::query()->sole()->status)->toBe(VoidRequestStatus::Pending);
    });

    it('voids on approval: restocks unreturned items and refunds each payment method', function () {
        $sale = ringUp([
            'items' => [['product_id' => $this->product->id, 'quantity' => 5]],
            'payments' => [['method' => 'gcash', 'amount' => '200', 'reference' => 'G9'], ['method' => 'cash', 'amount' => '300']],
        ]);
        app(SaleService::class)->processReturn($sale, [['sale_item_id' => $sale->items()->value('id'), 'quantity' => 1]], RefundMode::Cash, 'One broken', $this->cashier, $this->session);
        $request = app(SaleService::class)->requestVoid($sale->fresh(), $this->cashier, 'Customer cancelled');

        $this->actingAs(userWithRole(Role::Manager))
            ->post(route('void-requests.approve', $request), ['review_notes' => 'OK'])
            ->assertSessionHasNoErrors();

        $sale->refresh();
        expect($sale->status)->toBe(SaleStatus::Voided)
            ->and($sale->void_reason)->toBe('Customer cancelled')
            ->and($this->ledger->onHand($this->warehouse, $this->product))->toBe('20.000')
            ->and((float) $sale->payments()->where('method', 'cash')->sum('amount'))->toBe(0.0)
            ->and((float) $sale->payments()->where('method', 'gcash')->sum('amount'))->toBe(0.0)
            ->and($request->fresh()->status)->toBe(VoidRequestStatus::Approved);
    });

    it('leaves the sale untouched when the request is rejected', function () {
        $sale = ringUp(['items' => [['product_id' => $this->product->id, 'quantity' => 1]], 'payments' => [['method' => 'cash', 'amount' => '100']]]);
        $request = app(SaleService::class)->requestVoid($sale, $this->cashier, 'Oops');

        $this->actingAs(userWithRole(Role::Manager))
            ->post(route('void-requests.reject', $request), ['review_notes' => 'Item was taken home'])
            ->assertSessionHasNoErrors();

        expect($sale->fresh()->status)->toBe(SaleStatus::Completed)
            ->and($request->fresh()->status)->toBe(VoidRequestStatus::Rejected);
    });

    it('forbids cashiers from approving voids', function () {
        $sale = ringUp(['items' => [['product_id' => $this->product->id, 'quantity' => 1]], 'payments' => [['method' => 'cash', 'amount' => '100']]]);
        $request = app(SaleService::class)->requestVoid($sale, $this->cashier, 'Oops');

        $this->actingAs($this->cashier)->post(route('void-requests.approve', $request))->assertForbidden();
    });

    it('blocks payments and returns on a voided sale', function () {
        $customer = Customer::factory()->create(['credit_limit' => 0]);
        $sale = ringUp(['customer_id' => $customer->id, 'items' => [['product_id' => $this->product->id, 'quantity' => 1]], 'payments' => []]);
        app(SaleService::class)->approveVoid(app(SaleService::class)->requestVoid($sale, $this->cashier, 'x'), userWithRole(Role::Manager));

        $this->actingAs($this->cashier)
            ->post(route('sales.payments.store', $sale), ['method' => 'cash', 'amount' => '10'])
            ->assertSessionHasErrors(['sale' => "Sale {$sale->number} has been voided."]);
    });
});

it('shows a sale with its permissions for the viewer', function () {
    $sale = ringUp(['items' => [['product_id' => $this->product->id, 'quantity' => 1]], 'payments' => [['method' => 'cash', 'amount' => '100']]]);

    $this->actingAs($this->cashier)
        ->get(route('sales.show', $sale))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('sales/show')
            ->where('sale.number', $sale->number)
            ->where('can.requestVoid', true)
            ->where('can.return', false));
});

it('renders a printable receipt', function () {
    $sale = ringUp(['items' => [['product_id' => $this->product->id, 'quantity' => 1]], 'payments' => [['method' => 'cash', 'amount' => '100']]]);

    $this->actingAs($this->cashier)
        ->get(route('sales.receipt', $sale))
        ->assertInertia(fn ($page) => $page->component('print/receipt')->has('items', 1));
});
