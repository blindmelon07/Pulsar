<?php

namespace App\Http\Requests;

use App\Models\Product;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Database\Query\Builder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ProductRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        /** @var Product|null $product */
        $product = $this->route('product');

        return [
            'sku' => ['required', 'string', 'max:64', Rule::unique('products')->ignore($product)],
            'barcode' => ['nullable', 'string', 'max:64', Rule::unique('products')->ignore($product)],
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
            'category_id' => ['nullable', 'integer', Rule::exists('categories', 'id')],
            'unit_id' => ['required', 'integer', Rule::exists('units', 'id')],
            'cost' => ['required', 'numeric', 'min:0', 'max:9999999999'],
            'price' => ['required', 'numeric', 'min:0', 'max:9999999999'],
            'reorder_level' => ['required', 'numeric', 'min:0'],
            'is_active' => ['boolean'],
            'units' => ['array', 'max:10'],
            'units.*.unit_id' => ['required', 'integer', 'distinct', Rule::exists('units', 'id'), 'different:unit_id'],
            'units.*.conversion_factor' => ['required', 'numeric', 'gt:0', 'max:999999'],
            'units.*.price' => ['required', 'numeric', 'min:0', 'max:9999999999'],
            'units.*.barcode' => [
                'nullable', 'string', 'max:64', 'distinct',
                Rule::unique('product_units', 'barcode')->where(
                    fn (Builder $query) => $query->where('product_id', '!=', $product->id ?? 0),
                ),
            ],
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
            'unit_id' => 'base unit',
            'units.*.unit_id' => 'unit',
            'units.*.conversion_factor' => 'conversion',
            'units.*.price' => 'unit price',
            'units.*.barcode' => 'unit barcode',
        ];
    }

    /**
     * Get custom messages for validator errors.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'units.*.unit_id.different' => 'An alternate unit cannot be the same as the base unit.',
        ];
    }
}
