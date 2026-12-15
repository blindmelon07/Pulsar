<?php

namespace App\Support\Tenancy;

use App\Models\Tenant;
use Stancl\Tenancy\Jobs\DeleteDatabase;

/**
 * Drops a deleted business's database, unless it was made in the hosting control panel (manual database mode):
 * the app's database user cannot drop it there, so the super admin deletes it in the panel instead.
 */
class DeleteTenantDatabase extends DeleteDatabase
{
    public function handle(): void
    {
        if ($this->tenant instanceof Tenant && $this->tenant->usesExistingDatabase()) {
            return;
        }

        parent::handle();
    }
}
