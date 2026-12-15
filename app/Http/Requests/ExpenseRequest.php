<?php

namespace App\Http\Requests;

use App\Enums\PaymentMethod;
use App\Services\ExpenseService;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * @phpstan-import-type ExpenseData from ExpenseService
 */
class ExpenseRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'expense_category_id' => ['required', 'integer', Rule::exists('expense_categories', 'id')],
            'expense_date' => ['required', 'date', 'before_or_equal:today'],
            'payee' => ['nullable', 'string', 'max:255'],
            'description' => ['required', 'string', 'max:255'],
            'amount' => ['required', 'numeric', 'gt:0', 'max:99999999'],
            'method' => ['required', Rule::enum(PaymentMethod::class)->except([PaymentMethod::Exchange])],
            'reference' => ['nullable', 'string', 'max:64'],
            'from_register' => ['boolean'],
        ];
    }

    /**
     * Get custom attributes for validator errors.
     *
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['expense_category_id' => 'category'];
    }

    /**
     * @return ExpenseData
     */
    public function expenseData(): array
    {
        return [
            'expense_category_id' => $this->integer('expense_category_id'),
            'expense_date' => $this->string('expense_date')->value(),
            'payee' => $this->filled('payee') ? $this->string('payee')->value() : null,
            'description' => $this->string('description')->value(),
            'amount' => $this->string('amount')->value(),
            'method' => $this->string('method')->value(),
            'reference' => $this->filled('reference') ? $this->string('reference')->value() : null,
            'from_register' => $this->boolean('from_register'),
        ];
    }
}
