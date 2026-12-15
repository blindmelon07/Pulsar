<?php

namespace App\Services;

use App\Enums\Role;
use App\Mail\WelcomeToPulsar;
use App\Models\Tenant;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\StarterDataSeeder;
use Illuminate\Support\Facades\Mail;
use Stancl\Tenancy\Jobs\MigrateDatabase;
use Throwable;

/**
 * Signs up a new business: creates its tenant record and subdomain, its own database (created and migrated by
 * the TenantCreated listeners in TenancyServiceProvider), then seeds roles, the owner's admin account, the
 * company name and starter data inside it, and emails the owner a welcome. Anything that fails before the email
 * removes the half-made tenant and its database.
 *
 * In manual database mode (shared hosting) the database already exists, made in the hosting control panel: it is
 * checked first, the business is stored with its credentials instead of creating one, and a failure leaves the
 * database in place (only the tables made so far, which the super admin can drop before retrying).
 */
class TenantProvisioner
{
    /**
     * Subdomains that can never belong to a business.
     */
    public const RESERVED_SUBDOMAINS = [
        'www', 'app', 'api', 'admin', 'administrator', 'mail', 'email', 'smtp', 'ftp', 'support', 'help', 'billing',
        'status', 'blog', 'docs', 'dashboard', 'central', 'pulsar', 'login', 'register', 'signup', 'static', 'assets',
        'cdn', 'dev', 'test', 'staging', 'demo-admin',
    ];

    /**
     * @param  array{company_name: string, subdomain: string, name: string, email: string, password: string}  $data  password may already be hashed
     * @param  array{name: string, username: string, password: string}|null  $existingDatabase  an empty database made in the hosting control panel
     */
    public function provision(array $data, ?array $existingDatabase = null): Tenant
    {
        $databaseAttributes = [];

        if ($existingDatabase !== null) {
            app(ExistingTenantDatabase::class)->ensureUsable($existingDatabase);

            $databaseAttributes = [
                'tenancy_create_database' => false,
                'tenancy_db_name' => $existingDatabase['name'],
                'tenancy_db_username' => $existingDatabase['username'],
                'tenancy_db_password' => $existingDatabase['password'],
            ];
        }

        $tenant = new Tenant([
            'id' => $data['subdomain'],
            'name' => $data['company_name'],
            'owner_email' => $data['email'],
            'trial_ends_at' => now()->addDays((int) config('pulsar.billing.trial_days')),
            ...$databaseAttributes,
        ]);

        try {
            $tenant->save();

            if ($tenant->usesExistingDatabase()) {
                // CreateDatabase skips an existing database by returning false, which also stops the TenantCreated pipeline before MigrateDatabase.
                MigrateDatabase::dispatchSync($tenant);
            }

            $tenant->domains()->create(['domain' => $data['subdomain']]);

            $tenant->run(function () use ($data): void {
                (new RolesAndPermissionsSeeder)->run();
                (new StarterDataSeeder)->run();

                User::query()
                    ->create(['name' => $data['name'], 'email' => $data['email'], 'password' => $data['password'], 'is_active' => true])
                    ->assignRole(Role::Admin->value);

                app(CompanySettings::class)->update(['name' => $data['company_name'], 'email' => $data['email']]);
            });
        } catch (Throwable $exception) {
            if ($tenant->exists) {
                try {
                    $tenant->delete();
                } catch (Throwable $cleanupException) {
                    // A database that was never created cannot be dropped; keep the original error visible.
                    report($cleanupException);
                }
            }

            throw $exception;
        }

        try {
            Mail::to($data['email'])->send(new WelcomeToPulsar($tenant, $data['name']));
        } catch (Throwable $exception) {
            report($exception);
        }

        return $tenant;
    }
}
