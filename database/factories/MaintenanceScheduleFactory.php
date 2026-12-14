<?php

namespace Database\Factories;

use App\Models\MaintenanceSchedule;
use App\Models\Vehicle;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MaintenanceSchedule>
 */
class MaintenanceScheduleFactory extends Factory
{
    /**
     * Define the model's default state: an oil change every 5,000 km or 90 days.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'vehicle_id' => Vehicle::factory(),
            'name' => 'Change oil',
            'interval_km' => 5000,
            'interval_days' => 90,
            'is_active' => true,
        ];
    }
}
