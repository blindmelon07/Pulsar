<?php

namespace Database\Factories;

use App\Enums\EmploymentType;
use App\Enums\PayBasis;
use App\Models\Employee;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Employee>
 */
class EmployeeFactory extends Factory
{
    /**
     * Define the model's default state: a regular daily-paid employee working 8–5 with Sundays off.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => fake()->unique()->bothify('EMP-#####'),
            'first_name' => fake()->firstName(),
            'last_name' => fake()->lastName(),
            'position' => 'Staff',
            'employment_type' => EmploymentType::Regular,
            'hired_on' => '2025-01-01',
            'pay_basis' => PayBasis::Daily,
            'rate' => '650.00',
            'shift_start' => '08:00:00',
            'shift_end' => '17:00:00',
            'rest_days' => [7],
            'vacation_leave_days' => 5,
            'sick_leave_days' => 5,
            'has_government_deductions' => true,
            'is_active' => true,
        ];
    }

    public function monthly(string $salary = '26000.00'): static
    {
        return $this->state(fn (array $attributes) => [
            'pay_basis' => PayBasis::Monthly,
            'rate' => $salary,
        ]);
    }
}
