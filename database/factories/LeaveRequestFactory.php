<?php

namespace Database\Factories;

use App\Enums\LeaveStatus;
use App\Enums\LeaveType;
use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<LeaveRequest>
 */
class LeaveRequestFactory extends Factory
{
    /**
     * Define the model's default state: a pending one-day vacation leave.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'employee_id' => Employee::factory(),
            'type' => LeaveType::Vacation,
            'starts_on' => '2026-12-01',
            'ends_on' => '2026-12-01',
            'days' => 1,
            'status' => LeaveStatus::Pending,
            'user_id' => User::factory(),
        ];
    }

    public function approved(): static
    {
        return $this->state(fn (array $attributes) => ['status' => LeaveStatus::Approved, 'reviewed_at' => now()]);
    }
}
