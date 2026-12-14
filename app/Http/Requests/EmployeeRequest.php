<?php

namespace App\Http\Requests;

use App\Enums\EmploymentType;
use App\Enums\PayBasis;
use App\Models\Employee;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class EmployeeRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        /** @var Employee|null $employee */
        $employee = $this->route('employee');

        return [
            'user_id' => ['nullable', 'integer', Rule::exists('users', 'id'), Rule::unique('employees')->ignore($employee)],
            'code' => ['nullable', 'string', 'max:32', Rule::unique('employees')->ignore($employee)],
            'first_name' => ['required', 'string', 'max:255'],
            'last_name' => ['required', 'string', 'max:255'],
            'position' => ['nullable', 'string', 'max:255'],
            'department' => ['nullable', 'string', 'max:255'],
            'employment_type' => ['required', Rule::enum(EmploymentType::class)],
            'hired_on' => ['required', 'date'],
            'separated_on' => ['nullable', 'date', 'after_or_equal:hired_on'],
            'pay_basis' => ['required', Rule::enum(PayBasis::class)],
            'rate' => ['required', 'numeric', 'gt:0', 'max:9999999'],
            'shift_start' => ['required', 'date_format:H:i'],
            'shift_end' => ['required', 'date_format:H:i', 'after:shift_start'],
            'rest_days' => ['array', 'max:6'],
            'rest_days.*' => ['integer', 'between:1,7', 'distinct'],
            'vacation_leave_days' => ['required', 'numeric', 'min:0', 'max:365'],
            'sick_leave_days' => ['required', 'numeric', 'min:0', 'max:365'],
            'has_government_deductions' => ['boolean'],
            'tin' => ['nullable', 'string', 'max:32'],
            'sss_number' => ['nullable', 'string', 'max:32'],
            'philhealth_number' => ['nullable', 'string', 'max:32'],
            'pagibig_number' => ['nullable', 'string', 'max:32'],
            'phone' => ['nullable', 'string', 'max:32'],
            'address' => ['nullable', 'string', 'max:255'],
            'is_active' => ['boolean'],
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
            'user_id.unique' => 'This user is already linked to another employee.',
            'shift_end.after' => 'The shift must end after it starts (overnight shifts are not supported).',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function employeeData(): array
    {
        $data = $this->validated();
        $data['rest_days'] = array_values(array_map('intval', $data['rest_days'] ?? []));
        $data['shift_start'] .= ':00';
        $data['shift_end'] .= ':00';

        return $data;
    }
}
