<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call(RolesAndPermissionsSeeder::class);

        $admin = User::query()->firstOrCreate(
            ['email' => 'admin@pulsar.test'],
            ['name' => 'Administrator', 'password' => 'password', 'is_active' => true],
        );
        $admin->assignRole(Role::Admin->value);

        if (app()->isLocal()) {
            $this->call(DemoDataSeeder::class);
        }
    }
}
