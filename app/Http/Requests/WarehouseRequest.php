<?php

namespace App\Http\Requests;

use App\Enums\WarehouseType;
use App\Models\Warehouse;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class WarehouseRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        /** @var Warehouse|null $warehouse */
        $warehouse = $this->route('warehouse');

        return [
            'code' => ['required', 'string', 'max:32', Rule::unique('warehouses')->ignore($warehouse)],
            'name' => ['required', 'string', 'max:255'],
            'type' => ['required', Rule::enum(WarehouseType::class)],
            'address' => ['nullable', 'string', 'max:1000'],
            'vehicle_id' => ['nullable', 'integer', Rule::exists('vehicles', 'id'), Rule::unique('warehouses', 'vehicle_id')->ignore($warehouse)],
            'is_active' => ['boolean'],
        ];
    }
}
