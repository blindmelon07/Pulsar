<?php

namespace App\Support\Tenancy;

use App\Models\Tenant;
use Stancl\Tenancy\Bootstrappers\DatabaseTenancyBootstrapper as BaseDatabaseTenancyBootstrapper;
use Stancl\Tenancy\Contracts\Tenant as TenantContract;

/**
 * Switches to the business's database. A business on a database made in the hosting control panel (manual mode)
 * skips the package's "does it exist" check: that check asks INFORMATION_SCHEMA as the central database user,
 * which on shared hosting cannot see other users' databases, so it would report an existing database as missing.
 */
class DatabaseTenancyBootstrapper extends BaseDatabaseTenancyBootstrapper
{
    public function bootstrap(TenantContract $tenant): void
    {
        if ($tenant instanceof Tenant && $tenant->usesExistingDatabase()) {
            $this->database->connectToTenant($tenant);

            return;
        }

        parent::bootstrap($tenant);
    }
}
