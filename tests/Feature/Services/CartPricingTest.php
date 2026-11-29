<?php

use App\Enums\DiscountType;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Services\CartPricing;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    $this->pricing = app(CartPricing::class);
    $this->product = Product::factory()->create(['price' => '100.00', 'cost' => '60.00']);
});

it('prices lines from the database and ignores prices sent by the client', function () {
    $cart = $this->pricing->price([
        ['product_id' => $this->product->id, 'quantity' => 3, 'unit_price' => '1.00'],
    ]);

    expect($cart['lines'][0]['unit_price'])->toBe(10000)
        ->and($cart['subtotal'])->toBe(30000)
        ->and($cart['amount_due'])->toBe(30000);
});

it('honours item prices only when told to trust them', function () {
    $cart = $this->pricing->price([
        ['product_id' => $this->product->id, 'quantity' => 2, 'unit_price' => '90.00'],
    ], trustItemPrices: true);

    expect($cart['total'])->toBe(18000);
});

it('applies flat and percent line discounts', function () {
    $other = Product::factory()->create(['price' => '50.00']);

    $cart = $this->pricing->price([
        ['product_id' => $this->product->id, 'quantity' => 2, 'discount_type' => 'flat', 'discount_value' => '15'],
        ['product_id' => $other->id, 'quantity' => 4, 'discount_type' => 'percent', 'discount_value' => '10'],
    ]);

    expect($cart['lines'][0]['discount_amount'])->toBe(1500)
        ->and($cart['lines'][0]['line_total'])->toBe(18500)
        ->and($cart['lines'][1]['discount_amount'])->toBe(2000)
        ->and($cart['lines'][1]['line_total'])->toBe(18000)
        ->and($cart['subtotal'])->toBe(40000)
        ->and($cart['discount_total'])->toBe(3500);
});

it('applies the order discount after line discounts, then fees and withholding', function () {
    $cart = $this->pricing->price(
        [['product_id' => $this->product->id, 'quantity' => 10, 'discount_type' => 'flat', 'discount_value' => '100']],
        ['order_discount_type' => 'percent', 'order_discount_value' => '5', 'delivery_fee' => '150', 'surcharge' => '20', 'withholding_tax' => '9.00'],
    );

    // subtotal 1000, line discount 100 → 900, 5% order discount 45 → 855, +150 delivery +20 surcharge = 1025, -9 withholding
    expect($cart['order_discount'])->toBe(4500)
        ->and($cart['order_discount_type'])->toBe(DiscountType::Percent)
        ->and($cart['discount_total'])->toBe(14500)
        ->and($cart['total'])->toBe(102500)
        ->and($cart['amount_due'])->toBe(101600);
});

it('caps a discount at the value it applies to', function () {
    $cart = $this->pricing->price([
        ['product_id' => $this->product->id, 'quantity' => 1, 'discount_type' => 'flat', 'discount_value' => '500'],
    ]);

    expect($cart['lines'][0]['discount_amount'])->toBe(10000)
        ->and($cart['total'])->toBe(0);
});

it('prices an alternate selling unit and converts stock to base units', function () {
    $box = ProductUnit::factory()->create(['product_id' => $this->product->id, 'conversion_factor' => 24, 'price' => '2200.00']);

    $cart = $this->pricing->price([
        ['product_id' => $this->product->id, 'product_unit_id' => $box->id, 'quantity' => 2],
    ]);

    expect($cart['lines'][0]['unit_price'])->toBe(220000)
        ->and($cart['lines'][0]['base_quantity'])->toBe('48.000')
        ->and($cart['lines'][0]['unit_cost'])->toBe(144000)
        ->and($cart['total'])->toBe(440000);
});

it('rejects a unit that belongs to another product', function () {
    $foreignUnit = ProductUnit::factory()->create();

    $this->pricing->price([
        ['product_id' => $this->product->id, 'product_unit_id' => $foreignUnit->id, 'quantity' => 1],
    ]);
})->throws(ValidationException::class, 'That unit is not sold for');

it('rejects an inactive product', function () {
    $inactive = Product::factory()->inactive()->create();

    $this->pricing->price([['product_id' => $inactive->id, 'quantity' => 1]]);
})->throws(ValidationException::class, 'This product is not available for sale.');

it('rejects withholding tax larger than the total', function () {
    $this->pricing->price([['product_id' => $this->product->id, 'quantity' => 1]], ['withholding_tax' => '150']);
})->throws(ValidationException::class, 'Withholding tax cannot be more than the total.');
