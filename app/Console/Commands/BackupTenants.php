<?php

namespace App\Console\Commands;

use App\Models\Tenant;
use App\Models\TenantBackup;
use App\Services\TenantBackups;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Throwable;

#[Signature('pulsar:backup {--tenant=* : Only these businesses (default: all)}')]
#[Description('Back up every business (database and uploaded files) and delete backups past their retention period')]
class BackupTenants extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(TenantBackups $backups): int
    {
        $failures = 0;
        $tenantIds = (array) $this->option('tenant');

        Tenant::query()
            ->when($tenantIds !== [], fn ($query) => $query->whereKey($tenantIds))
            ->orderBy('id')
            ->each(function (Tenant $tenant) use ($backups, &$failures): void {
                try {
                    $backup = $backups->create($tenant, TenantBackup::KIND_SCHEDULED);
                    $this->line("{$tenant->id}: {$backup->path} (".number_format($backup->size / 1024, 1).' KB)');
                } catch (Throwable $exception) {
                    $failures++;
                    report($exception);
                    $this->error("{$tenant->id}: {$exception->getMessage()}");
                }
            });

        $pruned = $backups->prune();
        $this->info("Removed {$pruned} expired backup(s).");

        return $failures === 0 ? self::SUCCESS : self::FAILURE;
    }
}
