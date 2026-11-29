<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\CartRules;
use App\Services\CartPricing;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * @phpstan-import-type CartItem from CartPricing
 */
class QuotationRequest extends FormRequest
{
    use CartRules;

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            ...$this->cartRules(),
            'customer_id' => ['required', 'integer', Rule::exists('customers', 'id')->where('is_active', true)->whereNull('deleted_at')],
            'valid_until' => ['nullable', 'date', 'after_or_equal:today'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }

    /**
     * The validated quotation in the shape QuotationService::save() expects.
     *
     * @return array{customer_id: int, valid_until: string|null, notes: string|null, items: list<CartItem>, order_discount_type: string|null, order_discount_value: string|null, delivery_fee: string|null}
     */
    public function quotationData(): array
    {
        return [
            ...$this->cartAdjustments(),
            'customer_id' => $this->integer('customer_id'),
            'valid_until' => $this->optionalString('valid_until'),
            'notes' => $this->optionalString('notes'),
            'items' => $this->cartItems(),
        ];
    }

    /**
     * Get custom attributes for validator errors.
     *
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [...$this->cartAttributes(), 'customer_id' => 'customer'];
    }
}
