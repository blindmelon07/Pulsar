<?php

namespace Database\Factories;

use App\Models\CashRegister;
use App\Models\RegisterSession;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<RegisterSession>
 */
class RegisterSessionFactory extends Factory
{
    /**
     * Define the model's default state: an open session.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'cash_register_id' => CashRegister::factory(),
            'opened_by' => User::factory(),
            'opening_float' => 1000,
            'opened_at' => now(),
        ];
    }
}
