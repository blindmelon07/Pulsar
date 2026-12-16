<?php

namespace App\Http\Requests;

use App\Services\DiningOrderService;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Arr;

/**
 * Payment for all or part of a restaurant order. Paid like a POS sale, but the lines are picked from the order.
 *
 * @phpstan-import-type BillSelection from DiningOrderService
 */
class DiningPaymentRequest extends PosSaleRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            ...Arr::where(parent::rules(), fn (mixed $rules, string $field): bool => ! str_starts_with($field, 'items.')
                && ! in_array($field, ['delivery_fee', 'surcharge', 'withholding_tax'], true)),
            'items.*.id' => ['required', 'integer', 'distinct'],
            'items.*.quantity' => ['required', 'numeric', 'gt:0', 'max:999999'],
        ];
    }

    /**
     * @return BillSelection
     */
    public function selection(): array
    {
        return array_values(array_map(
            fn (mixed $item): array => ['id' => (int) ((array) $item)['id'], 'quantity' => (string) ((array) $item)['quantity']],
            (array) $this->validated('items', []),
        ));
    }
}
