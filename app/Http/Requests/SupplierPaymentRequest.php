<?php

namespace App\Http\Requests;

use App\Enums\PaymentMethod;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SupplierPaymentRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'method' => ['required', Rule::enum(PaymentMethod::class)->except([PaymentMethod::Exchange])],
            'amount' => ['required', 'numeric', 'gt:0', 'max:99999999'],
            'reference' => [Rule::requiredIf(fn (): bool => $this->input('method') !== PaymentMethod::Cash->value), 'nullable', 'string', 'max:64'],
            'paid_date' => ['required', 'date', 'before_or_equal:today'],
            'notes' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * Get custom messages for validator errors.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['reference.required' => 'Enter the cheque, transfer or GCash reference.'];
    }
}
