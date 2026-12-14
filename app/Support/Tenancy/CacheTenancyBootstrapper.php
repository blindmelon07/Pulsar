<?php

namespace App\Support\Tenancy;

use Illuminate\Cache\CacheManager;
use Spatie\Permission\PermissionRegistrar;
use Stancl\Tenancy\Contracts\TenancyBootstrapper;
use Stancl\Tenancy\Contracts\Tenant;

/**
 * Keeps each business's cache separate without cache tags (the database store has none): the cache prefix gets
 * the tenant id, resolved stores are rebuilt (so the database store also follows the switched connection), and
 * the permission registrar drops the roles and permissions it loaded for the previous tenant.
 */
class CacheTenancyBootstrapper implements TenancyBootstrapper
{
    private ?string $originalPrefix = null;

    public function __construct(private CacheManager $cache) {}

    public function bootstrap(Tenant $tenant): void
    {
        $this->originalPrefix ??= (string) config('cache.prefix');

        $this->switchPrefix($this->originalPrefix.'tenant_'.$tenant->getTenantKey().'_');
    }

    public function revert(): void
    {
        if ($this->originalPrefix !== null) {
            $this->switchPrefix($this->originalPrefix);
        }
    }

    private function switchPrefix(string $prefix): void
    {
        config(['cache.prefix' => $prefix]);

        foreach (array_keys((array) config('cache.stores')) as $store) {
            $this->cache->forgetDriver($store);
        }

        app(PermissionRegistrar::class)->initializeCache();
    }
}
