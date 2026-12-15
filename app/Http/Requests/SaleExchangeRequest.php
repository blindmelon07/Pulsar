<?php

namespace App\Http\Requests;

use App\Enums\PaymentMethod;
use App\Enums\RefundMode;
use App\Http\Requests\Concerns\CartRules;
use App\Services\CartPricing;
use App\Services\SaleService;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Items coming back (return_items) and the replacement cart (items), for SaleService::exchange().
 *
 * @phpstan-import-type CartItem from CartPricing
 * @phpstan-import-type TenderedPayment from SaleService
 * @phpstan-import-type Override from SaleService
 */
class SaleExchangeRequest extends FormRequest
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
            'return_items' => ['required', 'array', 'min:1'],
            'return_items.*.sale_item_id' => ['required', 'integer', 'distinct'],
            'return_items.*.quantity' => ['required', 'numeric', 'gt:0'],
            'refund_mode' => ['required', Rule::enum(RefundMode::class)->only([RefundMode::Cash, RefundMode::GCash, RefundMode::BankTransfer])],
            'reason' => ['required', 'string', 'max:255'],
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
     * @return list<array{sale_item_id: int, quantity: string}>
     */
    public function returnItems(): array
    {
        return collect((array) $this->validated('return_items'))
            ->map(fn (mixed $item): array => ['sale_item_id' => (int) ((array) $item)['sale_item_id'], 'quantity' => (string) ((array) $item)['quantity']])
            ->values()
            ->all();
    }

    /**
     * The replacement sale in the shape SaleService::exchange() expects.
     *
     * @return array{items: list<CartItem>, payments: list<TenderedPayment>, override: Override|null, order_discount_type: string|null, order_discount_value: string|null, delivery_fee: string|null}
     */
    public function replacementSale(): array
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
            'items' => $this->cartItems(),
            'payments' => $payments,
            'override' => $this->filled('override') ? [
                'email' => $this->optionalString('override.email'),
                'password' => $this->optionalString('override.password'),
            ] : null,
        ];
    }

    /**
     * Get custom attributes for validator errors.
     *
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [...$this->cartAttributes(), 'return_items.*.quantity' => 'quantity', 'refund_mode' => 'refund method', 'payments.*.amount' => 'payment amount'];
    }

    /**
     * Drop return lines left at zero so only items coming back are validated.
     */
    protected function prepareForValidation(): void
    {
        $this->merge(['return_items' => collect((array) $this->input('return_items', []))
            ->filter(fn (mixed $item): bool => is_array($item) && (float) ($item['quantity'] ?? 0) > 0)
            ->values()
            ->all()]);
    }
}
