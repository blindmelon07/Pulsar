<?php

namespace Database\Seeders;

use App\Models\SuperAdmin;
use App\Models\Tenant;
use App\Services\TenantProvisioner;
use Illuminate\Database\Seeder;

/**
 * Central database seed for local development: a super admin for /admin on the central domain and one demo
 * business (subdomain "demo") with its own database, roles, starter data and an owner admin account.
 * Safe to re-run: existing records are left as they are. In manual database mode (shared hosting) the app cannot
 * create databases, so only the super admin is seeded.
 *
 * Model events must stay on here, because the tenant's database is created and migrated by the TenantCreated listeners.
 */
class PlatformSeeder extends Seeder
{
    public const SUPER_ADMIN_EMAIL = 'superadmin@pulsar.test';

    public const TENANT_ID = 'demo';

    public const TENANT_ADMIN_EMAIL = 'admin@pulsar.test';

    /**
     * Run the database seeds.
     */
    public function run(TenantProvisioner $provisioner): void
    {
        SuperAdmin::query()->firstOrCreate(
            ['email' => self::SUPER_ADMIN_EMAIL],
            ['name' => 'Super Admin', 'password' => 'password'],
        );

        $this->command?->info('Super admin: '.url('/admin').' — '.self::SUPER_ADMIN_EMAIL.' / password');

        if (config('pulsar.tenant_databases') === 'manual') {
            $this->command?->warn('Manual database mode: no demo business seeded. Sign one up, then approve it at /admin with a database made in the hosting control panel.');

            return;
        }

        if (Tenant::query()->whereKey(self::TENANT_ID)->exists()) {
            $this->command?->info('Business "'.self::TENANT_ID.'" already exists, skipped.');

            return;
        }

        $tenant = $provisioner->provision([
            'company_name' => 'Demo Store',
            'subdomain' => self::TENANT_ID,
            'name' => 'Administrator',
            'email' => self::TENANT_ADMIN_EMAIL,
            'password' => 'password',
        ]);

        $this->command?->info('Business:'.$tenant->url().' — '.self::TENANT_ADMIN_EMAIL.' / password');
    }
}
