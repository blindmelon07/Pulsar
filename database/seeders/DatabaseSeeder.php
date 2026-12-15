<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * In the central database (`php artisan db:seed`), seed a super admin and one demo business. In a business
     * database (`php artisan tenants:seed`), seed roles, the admin account and, locally, demo data.
     *
     * Model events stay on for the central seed, since they create and migrate the business's database.
     */
    public function run(): void
    {
        if (! tenancy()->initialized) {
            $this->call(PlatformSeeder::class);

            return;
        }

        Model::withoutEvents(function (): void {
            $this->call(RolesAndPermissionsSeeder::class);

            $admin = User::query()->firstOrCreate(
                ['email' => 'admin@pulsar.test'],
                ['name' => 'Administrator', 'password' => 'password', 'is_active' => true],
            );
            $admin->assignRole(Role::Admin->value);

            if (app()->isLocal()) {
                $this->call(DemoDataSeeder::class);
            }
        });
    }
}
