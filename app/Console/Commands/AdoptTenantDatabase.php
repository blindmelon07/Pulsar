<?php

namespace App\Console\Commands;

use App\Models\Tenant;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

#[Signature('tenants:adopt {id : Subdomain for the business} {database : Existing database to use} {--name= : Business name} {--email= : Owner email}')]
#[Description('Register an existing single-business database (from before multi-tenancy) as a tenant, without re-creating or migrating it')]
class AdoptTenantDatabase extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $id = strtolower((string) $this->argument('id'));
        $database = (string) $this->argument('database');

        if (preg_match('/^[a-z0-9](?:[a-z0-9-]*[a-z0-9])?$/', $id) !== 1) {
            $this->error('The id must be lowercase letters, numbers and dashes.');

            return self::FAILURE;
        }

        if (Tenant::query()->whereKey($id)->exists()) {
            $this->error("A tenant called [{$id}] already exists.");

            return self::FAILURE;
        }

        /** @var Tenant $tenant */
        $tenant = Tenant::withoutEvents(fn (): Tenant => Tenant::query()->create([
            'id' => $id,
            'name' => $this->option('name') ?: ucfirst($id),
            'owner_email' => $this->option('email') ?: '',
            'trial_ends_at' => now()->addDays((int) config('pulsar.billing.trial_days')),
            'tenancy_db_name' => $database,
        ]));
        $tenant->domains()->create(['domain' => $id]);

        $source = storage_path('app/private');
        $target = storage_path(config('tenancy.filesystem.suffix_base').$id.'/app/private');

        if (File::isDirectory($source) && ! File::isDirectory($target)) {
            File::copyDirectory($source, $target);
            $this->line("Copied uploaded files to {$target}.");
        }

        $this->info("Tenant [{$id}] now uses the database [{$database}].");

        return self::SUCCESS;
    }
}
