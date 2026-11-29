<?php

namespace App\Http\Requests;

use App\Models\ExpenseCategory;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ExpenseCategoryRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        /** @var ExpenseCategory|null $category */
        $category = $this->route('expense_category');

        return [
            'name' => ['required', 'string', 'max:255', Rule::unique('expense_categories')->ignore($category)],
            'report_group' => ['required', Rule::in(config('pulsar.expense_report_groups'))],
            'is_active' => ['boolean'],
        ];
    }
}
