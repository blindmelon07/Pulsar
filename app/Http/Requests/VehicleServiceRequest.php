<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\PostsExpense;
use App\Services\FleetMaintenanceService;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * @phpstan-import-type ServiceData from FleetMaintenanceService
 */
class VehicleServiceRequest extends FormRequest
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
            'maintenance_schedule_id' => ['nullable', 'integer'],
            'service_date' => ['required', 'date', 'before_or_equal:today'],
            'odometer_km' => ['nullable', 'integer', 'min:0', 'max:9999999'],
            'description' => ['required', 'string', 'max:255'],
            'vendor' => ['nullable', 'string', 'max:255'],
            'cost' => ['required', 'numeric', 'min:0', 'max:99999999'],
            'notes' => ['nullable', 'string', 'max:1000'],
            ...$this->expenseRules(),
        ];
    }

    /**
     * @return ServiceData
     */
    public function serviceData(): array
    {
        return [
            'maintenance_schedule_id' => $this->filled('maintenance_schedule_id') ? $this->integer('maintenance_schedule_id') : null,
            'service_date' => $this->string('service_date')->value(),
            'odometer_km' => $this->filled('odometer_km') ? $this->integer('odometer_km') : null,
            'description' => $this->string('description')->value(),
            'vendor' => $this->filled('vendor') ? $this->string('vendor')->value() : null,
            'cost' => $this->string('cost')->value(),
            'notes' => $this->filled('notes') ? $this->string('notes')->value() : null,
            'expense' => $this->expensePosting(),
        ];
    }
}
