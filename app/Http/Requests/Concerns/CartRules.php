<?php

namespace App\Http\Requests\Concerns;

use App\Enums\DiscountType;
use Illuminate\Validation\Rule;

/**
 * Validation shared by every form that submits a priced cart (POS sales, quotations).
 * Prices are never accepted from the client; CartPricing looks them up.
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
}
