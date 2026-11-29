<?php

namespace App\Http\Requests\Concerns;

use App\Enums\DiscountType;
use App\Services\CartPricing;
use Illuminate\Validation\Rule;

/**
 * Validation shared by every form that submits a priced cart (POS sales, quotations).
 * Prices are never accepted from the client; CartPricing looks them up.
 *
 * @phpstan-import-type CartItem from CartPricing
 * @phpstan-import-type Adjustments from CartPricing
 */
trait CartRules
{
    /**
     * @return array<string, array<mixed>>
     */
    protected function cartRules(): array
    {
        return [
            'items' => ['required', 'array', 'min:1', 'max:200'],
            'items.*.product_id' => ['required', 'integer', Rule::exists('products', 'id')->whereNull('deleted_at')],
            'items.*.product_unit_id' => ['nullable', 'integer'],
            'items.*.quantity' => ['required', 'numeric', 'gt:0', 'max:999999'],
            'items.*.discount_type' => ['nullable', Rule::enum(DiscountType::class)],
            'items.*.discount_value' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'order_discount_type' => ['nullable', Rule::enum(DiscountType::class)],
            'order_discount_value' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'delivery_fee' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function cartAttributes(): array
    {
        return [
            'items.*.product_id' => 'product',
            'items.*.quantity' => 'quantity',
            'items.*.discount_value' => 'discount',
            'order_discount_value' => 'order discount',
        ];
    }

    /**
     * The validated cart lines in the shape CartPricing expects.
     *
     * @return list<CartItem>
     */
    public function cartItems(): array
    {
        $items = [];

        foreach ((array) $this->validated('items', []) as $item) {
            $item = (array) $item;
            $items[] = [
                'product_id' => (int) $item['product_id'],
                'product_unit_id' => isset($item['product_unit_id']) ? (int) $item['product_unit_id'] : null,
                'quantity' => (string) $item['quantity'],
                'discount_type' => isset($item['discount_type']) ? (string) $item['discount_type'] : null,
                'discount_value' => isset($item['discount_value']) ? (string) $item['discount_value'] : null,
            ];
        }

        return $items;
    }

    /**
     * Order-level discount and delivery fee.
     *
     * @return array{order_discount_type: string|null, order_discount_value: string|null, delivery_fee: string|null}
     */
    public function cartAdjustments(): array
    {
        return [
            'order_discount_type' => $this->optionalString('order_discount_type'),
            'order_discount_value' => $this->optionalString('order_discount_value'),
            'delivery_fee' => $this->optionalString('delivery_fee'),
        ];
    }

    private function optionalString(string $key): ?string
    {
        return $this->filled($key) ? $this->string($key)->value() : null;
    }
}
