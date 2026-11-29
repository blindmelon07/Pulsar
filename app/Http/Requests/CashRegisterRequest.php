<?php

namespace App\Http\Requests;

use App\Models\CashRegister;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CashRegisterRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        /** @var CashRegister|null $register */
        $register = $this->route('register');

        return [
            'code' => ['required', 'string', 'max:32', Rule::unique('cash_registers')->ignore($register)],
            'name' => ['required', 'string', 'max:255'],
            'warehouse_id' => ['required', 'integer', Rule::exists('warehouses', 'id')],
            'is_active' => ['boolean'],
        ];
    }

    /**
     * Get custom attributes for validator errors.
     *
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['warehouse_id' => 'warehouse'];
    }
}
