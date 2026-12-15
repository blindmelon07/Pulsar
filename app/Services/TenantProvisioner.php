<?php

namespace App\Services;

use App\Enums\Role;
use App\Mail\WelcomeToPulsar;
use App\Models\Tenant;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\StarterDataSeeder;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Signs up a new business: creates its tenant record and subdomain, its own database (created and migrated by
 * the TenantCreated listeners in TenancyServiceProvider), then seeds roles, the owner's admin account, the
 * company name and starter data inside it, and emails the owner a welcome. Anything that fails before the email
 * removes the half-made tenant and its database.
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
     */
    public function provision(array $data): Tenant
    {
        /** @var Tenant $tenant */
        $tenant = Tenant::query()->create([
            'id' => $data['subdomain'],
            'name' => $data['company_name'],
            'owner_email' => $data['email'],
            'trial_ends_at' => now()->addDays((int) config('pulsar.billing.trial_days')),
        ]);

        try {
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
            $tenant->delete();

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
