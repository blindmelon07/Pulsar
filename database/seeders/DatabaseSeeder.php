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
     * Seed a business database (run it with `php artisan tenants:seed`). The central database holds only
     * tenants and domains, so there is nothing to seed there.
     */
    public function run(): void
    {
        if (! tenancy()->initialized) {
            $this->command?->warn('Nothing to seed in the central database. Use: php artisan tenants:seed --tenants=<id>');

            return;
        }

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
