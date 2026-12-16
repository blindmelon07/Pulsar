<?php

namespace App\Services;

use App\Enums\DiscountType;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Support\Money;
use Illuminate\Validation\ValidationException;

/**
 * Prices a cart from the database (never from client-sent prices) and computes every total in centavos.
 *
 * Per line:  gross = unit price × qty, discount = flat amount or % of gross (capped at gross), line total = gross - discount.
 * Document:  subtotal = Σ gross; order discount applies to (subtotal - line discounts);
 *            total = subtotal - all discounts + delivery fee + surcharge + service charge; amount due = total - withholding tax.
 *
 * @phpstan-type CartItem array{product_id: int, product_unit_id?: int|null, quantity: string|int|float, discount_type?: string|null, discount_value?: string|int|float|null, unit_price?: string|int|float|null}
 * @phpstan-type PricedLine array{product: Product, product_unit_id: int|null, unit_name: string, conversion_factor: string, quantity: string, base_quantity: string, unit_price: int, unit_cost: int, discount_type: DiscountType|null, discount_value: int, discount_amount: int, line_total: int, modifiers?: list<array{option_id: int, group: string, name: string, price: string}>, notes?: string|null}
 * @phpstan-type Adjustments array{order_discount_type?: string|null, order_discount_value?: string|int|float|null, delivery_fee?: string|int|float|null, surcharge?: string|int|float|null, withholding_tax?: string|int|float|null, service_charge_percent?: string|int|float|null}
 * @phpstan-type PricedCart array{lines: list<PricedLine>, subtotal: int, line_discounts: int, order_discount_type: DiscountType|null, order_discount_value: int, order_discount: int, discount_total: int, delivery_fee: int, surcharge: int, service_charge: int, total: int, withholding_tax: int, amount_due: int}
 */
class CartPricing
{
    /**
     * @param  list<CartItem>  $items  unit_price is honoured only when $trustItemPrices is true (e.g. an approved quotation)
     * @param  Adjustments  $adjustments
     * @return PricedCart
     *
     * @throws ValidationException
     */
    public function price(array $items, array $adjustments = [], bool $trustItemPrices = false): array
    {
        $products = Product::query()
            ->with(['unit:id,abbreviation', 'units.unit:id,abbreviation'])
            ->findMany(array_column($items, 'product_id'))
            ->keyBy('id');

        $lines = [];

        foreach ($items as $index => $item) {
            /** @var Product|null $product */
            $product = $products->get($item['product_id']);

            if ($product === null || ! $product->is_active) {
                throw ValidationException::withMessages(["items.{$index}.product_id" => 'This product is not available for sale.']);
            }

            $lines[] = $this->priceLine($index, $product, $item, $trustItemPrices);
        }

        return $this->total($lines, $adjustments);
    }

    /**
     * Add up lines that are already priced and apply the order-level adjustments.
     * The service charge is a percent of the items after discounts.
     *
     * @param  list<PricedLine>  $lines
     * @param  Adjustments  $adjustments
     * @return PricedCart
     *
     * @throws ValidationException
     */
    public function total(array $lines, array $adjustments = []): array
    {
        $subtotal = 0;
        $lineDiscounts = 0;

        foreach ($lines as $line) {
            $subtotal += $line['line_total'] + $line['discount_amount'];
            $lineDiscounts += $line['discount_amount'];
        }

        $orderDiscountType = DiscountType::tryFrom((string) ($adjustments['order_discount_type'] ?? ''));
        $orderDiscountValue = $this->discountValue($orderDiscountType, $adjustments['order_discount_value'] ?? 0);
        $orderDiscount = $this->discountAmount($orderDiscountType, $orderDiscountValue, $subtotal - $lineDiscounts);

        $deliveryFee = Money::toCents($adjustments['delivery_fee'] ?? 0);
        $surcharge = Money::toCents($adjustments['surcharge'] ?? 0);
        $netItems = $subtotal - $lineDiscounts - $orderDiscount;
        $serviceCharge = (int) round($netItems * (float) ($adjustments['service_charge_percent'] ?? 0) / 100);
        $total = $netItems + $deliveryFee + $surcharge + $serviceCharge;
        $withholding = Money::toCents($adjustments['withholding_tax'] ?? 0);

        if ($withholding > $total) {
            throw ValidationException::withMessages(['withholding_tax' => 'Withholding tax cannot be more than the total.']);
        }

        return [
            'lines' => $lines,
            'subtotal' => $subtotal,
            'line_discounts' => $lineDiscounts,
            'order_discount_type' => $orderDiscount > 0 ? $orderDiscountType : null,
            'order_discount_value' => $orderDiscount > 0 ? $orderDiscountValue : 0,
            'order_discount' => $orderDiscount,
            'discount_total' => $lineDiscounts + $orderDiscount,
            'delivery_fee' => $deliveryFee,
            'surcharge' => $surcharge,
            'service_charge' => $serviceCharge,
            'total' => $total,
            'withholding_tax' => $withholding,
            'amount_due' => $total - $withholding,
        ];
    }

    /**
     * Total discount as a percent of the subtotal, used for the cashier discount limit.
     *
     * @param  PricedCart  $cart
     */
    public function discountPercent(array $cart): float
    {
        return $cart['subtotal'] > 0 ? $cart['discount_total'] / $cart['subtotal'] * 100 : 0.0;
    }

    /**
     * @param  CartItem  $item
     * @return PricedLine
     */
    private function priceLine(int $index, Product $product, array $item, bool $trustItemPrices): array
    {
        $productUnit = null;

        if (! empty($item['product_unit_id'])) {
            /** @var ProductUnit|null $productUnit */
            $productUnit = $product->units->firstWhere('id', (int) $item['product_unit_id']);

            if ($productUnit === null) {
                throw ValidationException::withMessages(["items.{$index}.product_unit_id" => "That unit is not sold for {$product->name}."]);
            }
        }

        $conversion = $productUnit ? (float) $productUnit->conversion_factor : 1.0;
        $quantity = round((float) $item['quantity'], 3);
        $listPrice = $productUnit ? $productUnit->price : $product->price;
        $unitPrice = $trustItemPrices && isset($item['unit_price']) ? Money::toCents($item['unit_price']) : Money::toCents($listPrice);
        $gross = (int) round($unitPrice * $quantity);

        $discountType = DiscountType::tryFrom((string) ($item['discount_type'] ?? ''));
        $discountValue = $this->discountValue($discountType, $item['discount_value'] ?? 0);
        $discount = $this->discountAmount($discountType, $discountValue, $gross);

        return [
            'product' => $product,
            'product_unit_id' => $productUnit?->id,
            'unit_name' => $productUnit ? $productUnit->unit->abbreviation : $product->unit->abbreviation,
            'conversion_factor' => number_format($conversion, 3, '.', ''),
            'quantity' => number_format($quantity, 3, '.', ''),
            'base_quantity' => number_format($quantity * $conversion, 3, '.', ''),
            'unit_price' => $unitPrice,
            'unit_cost' => (int) round(Money::toCents($product->cost) * $conversion),
            'discount_type' => $discount > 0 ? $discountType : null,
            'discount_value' => $discount > 0 ? $discountValue : 0,
            'discount_amount' => $discount,
            'line_total' => $gross - $discount,
        ];
    }

    /**
     * Percent values are stored ×100 (12.5% → 1250) so both kinds fit the same integer column math.
     */
    private function discountValue(?DiscountType $type, string|int|float|null $value): int
    {
        if ($type === null) {
            return 0;
        }

        return max(0, Money::toCents($value));
    }

    private function discountAmount(?DiscountType $type, int $value, int $base): int
    {
        $amount = match ($type) {
            DiscountType::Flat => $value,
            DiscountType::Percent => (int) round($base * min($value, 10000) / 10000),
            null => 0,
        };

        return min(max($amount, 0), max($base, 0));
    }
}
