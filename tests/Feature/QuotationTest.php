<?php

use App\Enums\QuotationStatus;
use App\Enums\Role;
use App\Models\Customer;
use App\Models\Quotation;
use App\Models\Sale;
use App\Models\Warehouse;
use App\Services\QuotationService;
use App\Services\StockLedger;

beforeEach(function () {
    $this->warehouse = Warehouse::factory()->create();
    $this->product = stockedProduct($this->warehouse, 30);
    $this->customer = Customer::factory()->create(['credit_limit' => 0, 'payment_terms_days' => 15]);
    $this->agent = userWithRole(Role::Agent);
    $this->service = app(QuotationService::class);
});

function quotationPayload(int $customerId, int $productId, array $overrides = []): array
{
    return [
        'customer_id' => $customerId,
        'valid_until' => now()->addWeek()->toDateString(),
        'items' => [['product_id' => $productId, 'quantity' => 10, 'discount_type' => 'flat', 'discount_value' => '50']],
        'delivery_fee' => '200',
        ...$overrides,
    ];
}

it('lets an agent create a quotation priced from the catalog', function () {
    $this->actingAs($this->agent)
        ->post(route('quotations.store'), quotationPayload($this->customer->id, $this->product->id))
        ->assertSessionHasNoErrors();

    $quotation = Quotation::query()->sole();
    expect($quotation->number)->toBe('QT-000001')
        ->and($quotation->status)->toBe(QuotationStatus::Draft)
        ->and($quotation->total)->toBe('1150.00');
});

it('forbids agents from approving', function () {
    $quotation = $this->service->save(null, quotationPayload($this->customer->id, $this->product->id), $this->agent);

    $this->actingAs($this->agent)->post(route('quotations.approve', $quotation))->assertForbidden();
});

it('sends an edited quotation back for approval', function () {
    $manager = userWithRole(Role::Manager);
    $quotation = $this->service->save(null, quotationPayload($this->customer->id, $this->product->id), $this->agent);
    $this->service->reject($quotation, $manager);

    $this->actingAs($this->agent)
        ->put(route('quotations.update', $quotation), quotationPayload($this->customer->id, $this->product->id, ['delivery_fee' => '0']))
        ->assertSessionHasNoErrors();

    expect($quotation->fresh())
        ->status->toBe(QuotationStatus::Draft)
        ->total->toBe('950.00');
});

it('converts an approved quotation at the quoted price and carries the down payment', function () {
    $manager = userWithRole(Role::Manager);
    $quotation = $this->service->save(null, quotationPayload($this->customer->id, $this->product->id), $this->agent);
    $this->actingAs($manager)->post(route('quotations.approve', $quotation))->assertSessionHasNoErrors();
    $this->actingAs($manager)
        ->post(route('quotations.payments.store', $quotation), ['method' => 'gcash', 'amount' => '500', 'reference' => 'GC-55'])
        ->assertSessionHasNoErrors();

    $this->product->update(['price' => '999.00']);

    $this->actingAs($manager)
        ->post(route('quotations.convert', $quotation), ['warehouse_id' => $this->warehouse->id])
        ->assertRedirect();

    $sale = Sale::query()->sole();
    expect($sale->amount_due)->toBe('1150.00')
        ->and($sale->amount_paid)->toBe('500.00')
        ->and($sale->balance)->toBe('650.00')
        ->and($sale->quotation_id)->toBe($quotation->id)
        ->and($sale->payments()->count())->toBe(1)
        ->and($quotation->fresh()->status)->toBe(QuotationStatus::Converted)
        ->and($quotation->fresh()->sale_id)->toBe($sale->id)
        ->and(app(StockLedger::class)->onHand($this->warehouse, $this->product))->toBe('20.000');
});

it('will not convert a quotation that is not approved', function () {
    $quotation = $this->service->save(null, quotationPayload($this->customer->id, $this->product->id), $this->agent);

    $this->actingAs(userWithRole(Role::Manager))
        ->post(route('quotations.convert', $quotation), ['warehouse_id' => $this->warehouse->id])
        ->assertSessionHasErrors(['quotation' => 'Only approved quotations can be converted to a sale.']);
});

it('caps down payments at the quotation total', function () {
    $manager = userWithRole(Role::Manager);
    $quotation = $this->service->approve($this->service->save(null, quotationPayload($this->customer->id, $this->product->id), $this->agent), $manager);

    $this->actingAs($manager)
        ->post(route('quotations.payments.store', $quotation), ['method' => 'cash', 'amount' => '2000'])
        ->assertSessionHasErrors('amount');
});

it('requires a customer and at least one item', function () {
    $this->actingAs($this->agent)
        ->post(route('quotations.store'), ['items' => []])
        ->assertSessionHasErrors(['customer_id', 'items']);
});
