<?php

namespace App\Http\Requests\Concerns;

use App\Enums\PaymentMethod;
use Illuminate\Validation\Rule;

/**
 * Optional "also record this as an expense" fields shared by fleet log forms.
 */
trait PostsExpense
{
    /**
     * @return array<string, array<mixed>>
     */
    protected function expenseRules(): array
    {
        return [
            'post_expense' => ['boolean'],
            'expense_category_id' => ['nullable', 'required_if_accepted:post_expense', 'integer', Rule::exists('expense_categories', 'id')],
            'method' => ['nullable', 'required_if_accepted:post_expense', Rule::enum(PaymentMethod::class)->except([PaymentMethod::Exchange])],
            'reference' => ['nullable', 'string', 'max:64'],
        ];
    }

    /**
     * @return array{expense_category_id: int, method: string, reference: string|null}|null
     */
    protected function expensePosting(): ?array
    {
        if (! $this->boolean('post_expense')) {
            return null;
        }

        return [
            'expense_category_id' => $this->integer('expense_category_id'),
            'method' => $this->string('method')->value(),
            'reference' => $this->filled('reference') ? $this->string('reference')->value() : null,
        ];
    }
}
