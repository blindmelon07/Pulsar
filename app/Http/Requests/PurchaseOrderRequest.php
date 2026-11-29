<?php

namespace App\Http\Requests;

use App\Services\PurchaseService;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * @phpstan-import-type PurchaseData from PurchaseService
 */
class PurchaseOrderRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'supplier_id' => ['required', 'integer', Rule::exists('suppliers', 'id')->where('is_active', true)->whereNull('deleted_at')],
            'warehouse_id' => ['required', 'integer', Rule::exists('warehouses', 'id')->where('is_active', true)],
            'order_date' => ['required', 'date'],
            'expected_date' => ['nullable', 'date', 'after_or_equal:order_date'],
            'shipping_fee' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'items' => ['required', 'array', 'min:1', 'max:200'],
            'items.*.product_id' => ['required', 'integer', Rule::exists('products', 'id')->whereNull('deleted_at')],
            'items.*.product_unit_id' => ['nullable', 'integer'],
            'items.*.quantity' => ['required', 'numeric', 'gt:0', 'max:999999'],
            'items.*.unit_cost' => ['required', 'numeric', 'min:0', 'max:9999999'],
        ];
    }

    /**
     * Get custom attributes for validator errors.
     *
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'supplier_id' => 'supplier',
            'warehouse_id' => 'warehouse',
            'items.*.product_id' => 'product',
            'items.*.quantity' => 'quantity',
            'items.*.unit_cost' => 'unit cost',
        ];
    }

    /**
     * @return PurchaseData
     */
    public function purchaseData(): array
    {
        $items = [];

        foreach ((array) $this->validated('items', []) as $item) {
            $item = (array) $item;
            $items[] = [
                'product_id' => (int) $item['product_id'],
                'product_unit_id' => isset($item['product_unit_id']) ? (int) $item['product_unit_id'] : null,
                'quantity' => (string) $item['quantity'],
                'unit_cost' => (string) $item['unit_cost'],
            ];
        }

        return [
            'supplier_id' => $this->integer('supplier_id'),
            'warehouse_id' => $this->integer('warehouse_id'),
            'order_date' => $this->string('order_date')->value(),
            'expected_date' => $this->filled('expected_date') ? $this->string('expected_date')->value() : null,
            'shipping_fee' => $this->filled('shipping_fee') ? $this->string('shipping_fee')->value() : null,
            'notes' => $this->filled('notes') ? $this->string('notes')->value() : null,
            'items' => $items,
        ];
    }
}
