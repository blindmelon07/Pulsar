<?php

namespace App\Http\Requests;

use App\Enums\PaymentMethod;
use App\Http\Requests\Concerns\CartRules;
use App\Services\CartPricing;
use App\Services\SaleService;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * @phpstan-import-type CartItem from CartPricing
 * @phpstan-import-type TenderedPayment from SaleService
 * @phpstan-import-type Override from SaleService
 */
class PosSaleRequest extends FormRequest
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
            'customer_id' => ['nullable', 'integer', Rule::exists('customers', 'id')->where('is_active', true)->whereNull('deleted_at')],
            'reference_number' => ['nullable', 'string', 'max:64'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'surcharge' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'withholding_tax' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'payments' => ['array', 'max:5'],
            'payments.*.method' => ['required', Rule::enum(PaymentMethod::class)->except([PaymentMethod::Exchange])],
            'payments.*.amount' => ['required', 'numeric', 'min:0', 'max:99999999'],
            'payments.*.reference' => ['nullable', 'string', 'max:64'],
            'override' => ['nullable', 'array'],
            'override.email' => ['nullable', 'string', 'max:255'],
            'override.password' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * The validated sale in the shape SaleService::create() expects.
     *
     * @return array{customer_id: int|null, reference_number: string|null, notes: string|null, items: list<CartItem>, payments: list<TenderedPayment>, override: Override|null, order_discount_type: string|null, order_discount_value: string|null, delivery_fee: string|null, surcharge: string|null, withholding_tax: string|null}
     */
    public function saleData(): array
    {
        $payments = [];

        foreach ((array) $this->validated('payments', []) as $payment) {
            $payment = (array) $payment;
            $payments[] = [
                'method' => (string) $payment['method'],
                'amount' => (string) $payment['amount'],
                'reference' => isset($payment['reference']) ? (string) $payment['reference'] : null,
            ];
        }

        return [
            ...$this->cartAdjustments(),
            'customer_id' => $this->filled('customer_id') ? $this->integer('customer_id') : null,
            'reference_number' => $this->optionalString('reference_number'),
            'notes' => $this->optionalString('notes'),
            'items' => $this->cartItems(),
            'payments' => $payments,
            'override' => $this->filled('override') ? [
                'email' => $this->optionalString('override.email'),
                'password' => $this->optionalString('override.password'),
            ] : null,
            'surcharge' => $this->optionalString('surcharge'),
            'withholding_tax' => $this->optionalString('withholding_tax'),
        ];
    }

    /**
     * Get custom attributes for validator errors.
     *
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [...$this->cartAttributes(), 'customer_id' => 'customer', 'payments.*.amount' => 'payment amount'];
    }
}
