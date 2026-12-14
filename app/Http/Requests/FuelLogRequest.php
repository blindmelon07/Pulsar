<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\PostsExpense;
use App\Services\FleetMaintenanceService;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * @phpstan-import-type FuelData from FleetMaintenanceService
 */
class FuelLogRequest extends FormRequest
{
    use PostsExpense;

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'agent_id' => ['nullable', 'integer', Rule::exists('agents', 'id')],
            'fuel_date' => ['required', 'date', 'before_or_equal:today'],
            'odometer_km' => ['required', 'integer', 'min:1', 'max:9999999'],
            'liters' => ['required', 'numeric', 'gt:0', 'max:999999'],
            'amount' => ['required', 'numeric', 'gt:0', 'max:99999999'],
            'station' => ['nullable', 'string', 'max:255'],
            ...$this->expenseRules(),
        ];
    }

    /**
     * @return FuelData
     */
    public function fuelData(): array
    {
        return [
            'agent_id' => $this->filled('agent_id') ? $this->integer('agent_id') : null,
            'fuel_date' => $this->string('fuel_date')->value(),
            'odometer_km' => $this->integer('odometer_km'),
            'liters' => number_format((float) $this->input('liters'), 2, '.', ''),
            'amount' => number_format((float) $this->input('amount'), 2, '.', ''),
            'station' => $this->filled('station') ? $this->string('station')->value() : null,
            'expense' => $this->expensePosting(),
        ];
    }
}
