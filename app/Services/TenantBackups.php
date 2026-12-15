<?php

namespace App\Services;

use App\Models\SubscriptionPayment;
use App\Models\Tenant;
use App\Models\TenantBackup;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use ZipArchive;

/**
 * Backs up one business into a single zip: its database (a mysqldump, or the SQLite file), its uploaded files,
 * and its central records (tenant row and subscription payments) as JSON. Zips go to config('pulsar.backups.disk')
 * as <tenant>/<tenant>-<timestamp>-<kind>.zip and are listed in tenant_backups.
 */
class TenantBackups
{
    public function create(Tenant $tenant, string $kind): TenantBackup
    {
        $workDir = storage_path('app/backup-work/'.Str::random(16));
        File::ensureDirectoryExists($workDir);

        try {
            $zipPath = $workDir.'/backup.zip';
            $zip = new ZipArchive;

            if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException("Could not create the backup zip for {$tenant->id}.");
            }

            $this->addDatabase($zip, $tenant, $workDir);
            $this->addFiles($zip, $tenant);
            $zip->addFromString('central.json', (string) json_encode($this->centralRecords($tenant), JSON_PRETTY_PRINT));
            $zip->close();

            $disk = (string) config('pulsar.backups.disk');
            $path = "{$tenant->id}/{$tenant->id}-".now()->format('Ymd-His')."-{$kind}.zip";
            $stream = fopen($zipPath, 'rb');
            Storage::disk($disk)->writeStream($path, $stream);
            if (is_resource($stream)) {
                fclose($stream);
            }

            return TenantBackup::query()->create([
                'tenant_id' => $tenant->id,
                'tenant_name' => $tenant->name,
                'kind' => $kind,
                'disk' => $disk,
                'path' => $path,
                'size' => (int) filesize($zipPath),
            ]);
        } finally {
            File::deleteDirectory($workDir);
        }
    }

    /**
     * Delete backups past their retention period, files first.
     */
    public function prune(): int
    {
        $expired = TenantBackup::query()
            ->where(fn ($query) => $query
                ->where(fn ($query) => $query->where('kind', '!=', TenantBackup::KIND_FINAL)->where('created_at', '<', now()->subDays((int) config('pulsar.backups.keep_days'))))
                ->orWhere(fn ($query) => $query->where('kind', TenantBackup::KIND_FINAL)->where('created_at', '<', now()->subDays((int) config('pulsar.backups.keep_final_days')))))
            ->get();

        foreach ($expired as $backup) {
            Storage::disk($backup->disk)->delete($backup->path);
            $backup->delete();
        }

        return $expired->count();
    }

    private function addDatabase(ZipArchive $zip, Tenant $tenant, string $workDir): void
    {
        /** @var array{driver: string, host?: string, port?: string|int, username?: string, password?: string, database: string} $connection */
        $connection = $tenant->database()->connection();

        if ($connection['driver'] === 'sqlite') {
            if (! is_file($connection['database'])) {
                throw new RuntimeException("The database file for {$tenant->id} is missing.");
            }

            $zip->addFile($connection['database'], 'database.sqlite');

            return;
        }

        if (! in_array($connection['driver'], ['mysql', 'mariadb'], true)) {
            throw new RuntimeException("Backups do not support the {$connection['driver']} driver yet.");
        }

        $sqlPath = $workDir.'/database.sql';
        Process::timeout(1800)
            ->env(['MYSQL_PWD' => (string) ($connection['password'] ?? '')])
            ->run([
                (string) config('pulsar.backups.mysqldump'),
                '--host='.($connection['host'] ?? '127.0.0.1'),
                '--port='.($connection['port'] ?? 3306),
                '--user='.($connection['username'] ?? 'root'),
                '--single-transaction',
                '--quick',
                '--routines',
                '--no-tablespaces',
                '--default-character-set=utf8mb4',
                '--result-file='.$sqlPath,
                $connection['database'],
            ])
            ->throw();

        $zip->addFile($sqlPath, 'database.sql');
    }

    /**
     * The business's uploads (logo, delivery proofs) under files/.
     */
    private function addFiles(ZipArchive $zip, Tenant $tenant): void
    {
        $root = storage_path(config('tenancy.filesystem.suffix_base').$tenant->id);

        if (! is_dir($root)) {
            return;
        }

        foreach (File::allFiles($root) as $file) {
            $zip->addFile($file->getPathname(), 'files/'.str_replace('\\', '/', $file->getRelativePathname()));
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function centralRecords(Tenant $tenant): array
    {
        return [
            'tenant' => $tenant->attributesToArray(),
            'domains' => $tenant->domains()->pluck('domain')->all(),
            'subscription_payments' => SubscriptionPayment::query()->where('tenant_id', $tenant->id)->get()->toArray(),
            'backed_up_at' => now()->toIso8601String(),
        ];
    }
}
