<?php

namespace Database\Factories;

use App\Models\RegisterSession;
use App\Models\RegisterSessionCorrection;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<RegisterSessionCorrection>
 */
class RegisterSessionCorrectionFactory extends Factory
{
    /**
     * Define the model's default state: a recount that found 100 more than first counted.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'register_session_id' => RegisterSession::factory(),
            'user_id' => User::factory(),
            'previous_counted_cash' => '1000.00',
            'counted_cash' => '1100.00',
            'previous_breakdown' => ['1000' => 1],
            'cash_breakdown' => ['1000' => 1, '100' => 1],
            'reason' => fake()->sentence(),
        ];
    }
}
