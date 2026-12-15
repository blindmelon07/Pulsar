<?php

namespace Tests;

use App\Enums\Plan;
use App\Models\Tenant;
use App\Support\Tenancy\CacheTenancyBootstrapper;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\URL;

/**
 * Every test starts inside a business ("acme", served on acme.localhost). Central and tenant migrations share
 * the one in-memory database, so only the cache bootstrapper is active: no database or storage switching.
 * Central tests (sign-up) call useCentralContext() to leave the tenant and restore the real bootstrappers.
 */
abstract class TestCase extends BaseTestCase
{
    use RefreshDatabase;

    /**
     * @var list<class-string>
     */
    private array $tenancyBootstrappers = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenancyBootstrappers = config('tenancy.bootstrappers');
        config(['tenancy.bootstrappers' => [CacheTenancyBootstrapper::class]]);

        $tenant = Tenant::withoutEvents(fn (): Tenant => Tenant::query()->create([
            'id' => 'acme', 'name' => 'Acme Trading', 'owner_email' => 'owner@acme.test',
            'plan' => Plan::Enterprise, 'paid_until' => '2099-12-31 00:00:00',
        ]));
        $tenant->domains()->create(['domain' => 'acme']);

        tenancy()->initialize($tenant);
        URL::forceRootUrl('http://acme.localhost');
    }

    /**
     * Leave the test business and serve requests from the central domain with the configured bootstrappers.
     */
    protected function useCentralContext(): void
    {
        tenancy()->end();
        config(['tenancy.bootstrappers' => $this->tenancyBootstrappers]);
        URL::forceRootUrl('http://localhost');
    }

    /**
     * @return array<string, mixed>
     */
    protected function migrateFreshUsing(): array
    {
        return ['--drop-views' => false, '--seed' => false, ...$this->migrationPaths()];
    }

    /**
     * @return array{'--path': list<string>, '--realpath': true}
     */
    private function migrationPaths(): array
    {
        return ['--path' => [database_path('migrations'), database_path('migrations/tenant')], '--realpath' => true];
    }
}
