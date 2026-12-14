<?php

namespace App\Models;

use Stancl\Tenancy\Contracts\TenantWithDatabase;
use Stancl\Tenancy\Database\Concerns\HasDatabase;
use Stancl\Tenancy\Database\Concerns\HasDomains;
use Stancl\Tenancy\Database\Models\Tenant as BaseTenant;

/**
 * A subscribing business. Lives in the central database; its id doubles as its subdomain and names its own
 * database, where all of its POS, inventory, distribution and HR data is kept.
 *
 * @property string $id
 * @property string $name
 * @property string $owner_email
 */
class Tenant extends BaseTenant implements TenantWithDatabase
{
    use HasDatabase, HasDomains;

    /**
     * @return list<string>
     */
    public static function getCustomColumns(): array
    {
        return ['id', 'name', 'owner_email'];
    }
}
