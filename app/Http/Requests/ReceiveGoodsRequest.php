<?php

namespace App\Http\Requests;

use App\Services\PurchaseService;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * @phpstan-import-type ReceiptData from PurchaseService
 */
class ReceiveGoodsRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'received_date' => ['required', 'date', 'before_or_equal:today'],
            'supplier_invoice_number' => ['nullable', 'string', 'max:64'],
            'supplier_invoice_date' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.purchase_order_item_id' => ['required', 'integer', 'distinct'],
            'items.*.quantity' => ['nullable', 'numeric', 'min:0', 'max:999999'],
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
        return ['items.*.quantity' => 'quantity', 'items.*.unit_cost' => 'unit cost', 'supplier_invoice_number' => 'supplier invoice (SI) number'];
    }

    /**
     * @return ReceiptData
     */
    public function receiptData(): array
    {
        $items = [];

        foreach ((array) $this->validated('items', []) as $item) {
            $item = (array) $item;
            $items[] = [
                'purchase_order_item_id' => (int) $item['purchase_order_item_id'],
                'quantity' => (string) ($item['quantity'] ?? '0'),
                'unit_cost' => (string) $item['unit_cost'],
            ];
        }

        return [
            'received_date' => $this->string('received_date')->value(),
            'supplier_invoice_number' => $this->filled('supplier_invoice_number') ? $this->string('supplier_invoice_number')->value() : null,
            'supplier_invoice_date' => $this->filled('supplier_invoice_date') ? $this->string('supplier_invoice_date')->value() : null,
            'notes' => $this->filled('notes') ? $this->string('notes')->value() : null,
            'items' => $items,
        ];
    }
}
