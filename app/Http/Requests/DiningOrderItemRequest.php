<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class DiningOrderItemRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'product_id' => ['required', 'integer'],
            'product_unit_id' => ['nullable', 'integer'],
            'quantity' => ['required', 'numeric', 'min:0.001', 'max:9999'],
            'modifier_option_ids' => ['array', 'max:50'],
            'modifier_option_ids.*' => ['integer', 'distinct'],
            'notes' => ['nullable', 'string', 'max:200'],
        ];
    }

    /**
     * The validated item in the shape DiningOrderService::addItem() expects.
     *
     * @return array{product_id: int, product_unit_id: int|null, quantity: string, modifier_option_ids: list<int>, notes: string|null}
     */
    public function itemData(): array
    {
        return [
            'product_id' => $this->integer('product_id'),
            'product_unit_id' => $this->filled('product_unit_id') ? $this->integer('product_unit_id') : null,
            'quantity' => $this->string('quantity')->value(),
            'modifier_option_ids' => array_values(array_map(intval(...), (array) $this->validated('modifier_option_ids', []))),
            'notes' => $this->filled('notes') ? $this->string('notes')->trim()->value() : null,
        ];
    }
}
