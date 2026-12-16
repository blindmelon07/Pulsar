<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ModifierGroupRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100'],
            'min_select' => ['required', 'integer', 'min:0', 'max:20', 'lte:max_select'],
            'max_select' => ['required', 'integer', 'min:1', 'max:20'],
            'options' => ['required', 'array', 'min:1', 'max:50'],
            'options.*.id' => ['nullable', 'integer'],
            'options.*.name' => ['required', 'string', 'max:100', 'distinct:ignore_case'],
            'options.*.price' => ['required', 'numeric', 'min:0', 'max:9999999'],
            'options.*.ingredient_id' => ['nullable', 'integer', Rule::exists('products', 'id')->whereNull('deleted_at')],
            'options.*.ingredient_quantity' => ['nullable', 'required_with:options.*.ingredient_id', 'numeric', 'min:0.001', 'max:999999'],
        ];
    }

    /**
     * Get custom attributes for validator errors.
     *
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'min_select' => 'minimum',
            'max_select' => 'maximum',
            'options.*.name' => 'choice name',
            'options.*.price' => 'extra price',
            'options.*.ingredient_id' => 'ingredient',
            'options.*.ingredient_quantity' => 'ingredient quantity',
        ];
    }
}
