<?php

use App\Models\SuperAdmin;
use App\Models\Tenant;
use App\Models\TenantBackup;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    $this->useCentralContext();
    Storage::fake('backups');

    $this->databaseFile = database_path('pulsar_acme');
    $this->filesRoot = storage_path('tenantacme');
    file_put_contents($this->databaseFile, 'acme sqlite database');
    File::ensureDirectoryExists($this->filesRoot.'/app/private/company');
    file_put_contents($this->filesRoot.'/app/private/company/logo.png', 'logo bytes');
});

afterEach(function () {
    File::delete($this->databaseFile);
    File::deleteDirectory($this->filesRoot);
});

/**
 * @return list<string>
 */
function backupEntries(TenantBackup $backup): array
{
    $zip = new ZipArchive;
    $zip->open(Storage::disk('backups')->path($backup->path));
    $entries = [];
    for ($index = 0; $index < $zip->numFiles; $index++) {
        $entries[] = (string) $zip->getNameIndex($index);
    }
    $zip->close();
    sort($entries);

    return $entries;
}

it('backs up each business database, files and central records nightly, and prunes old backups', function () {
    $old = TenantBackup::query()->create(['tenant_id' => 'acme', 'tenant_name' => 'Acme', 'kind' => 'scheduled', 'disk' => 'backups', 'path' => 'acme/old.zip', 'size' => 1]);
    $oldFinal = TenantBackup::query()->create(['tenant_id' => 'gone', 'tenant_name' => 'Gone', 'kind' => 'final', 'disk' => 'backups', 'path' => 'gone/final.zip', 'size' => 1]);
    Storage::disk('backups')->put('acme/old.zip', 'x');
    TenantBackup::query()->whereKey([$old->id, $oldFinal->id])->update(['created_at' => now()->subDays(20)]);

    expect(Artisan::call('pulsar:backup'))->toBe(0);

    $backup = TenantBackup::query()->where('kind', 'scheduled')->sole();
    expect($backup->tenant_id)->toBe('acme')
        ->and($backup->path)->toStartWith('acme/acme-')
        ->and(backupEntries($backup))->toBe(['central.json', 'database.sqlite', 'files/app/private/company/logo.png'])
        ->and(TenantBackup::query()->whereKey($old->id)->exists())->toBeFalse()
        ->and(TenantBackup::query()->whereKey($oldFinal->id)->exists())->toBeTrue();
    Storage::disk('backups')->assertMissing('acme/old.zip');
});

it('lets a super admin back up, download, and delete a business after a final backup', function () {
    $superAdmin = SuperAdmin::query()->create(['name' => 'Ops', 'email' => 'ops@pulsar.test', 'password' => 'secret-pass']);
    $this->actingAs($superAdmin, 'super_admin');

    $this->post('http://localhost/admin/tenants/acme/backups')->assertSessionHasNoErrors();
    $backup = TenantBackup::query()->where('kind', 'manual')->sole();
    $this->get("http://localhost/admin/backups/{$backup->id}/download")->assertDownload($backup->fileName());

    $this->delete('http://localhost/admin/tenants/acme', ['confirm' => 'wrong'])->assertSessionHasErrors('confirm');
    expect(Tenant::query()->whereKey('acme')->exists())->toBeTrue();

    $this->delete('http://localhost/admin/tenants/acme', ['confirm' => 'acme'])->assertRedirect('/admin/tenants');

    $final = TenantBackup::query()->where('kind', 'final')->sole();
    expect(Tenant::query()->whereKey('acme')->exists())->toBeFalse()
        ->and(backupEntries($final))->toContain('database.sqlite')
        ->and(is_file($this->databaseFile))->toBeFalse()
        ->and(is_dir($this->filesRoot))->toBeFalse();
});

it('keeps guests away from backups', function () {
    $backup = TenantBackup::query()->create(['tenant_id' => 'acme', 'tenant_name' => 'Acme', 'kind' => 'manual', 'disk' => 'backups', 'path' => 'acme/a.zip', 'size' => 1]);

    $this->get("http://localhost/admin/backups/{$backup->id}/download")->assertRedirect('http://localhost/admin/login');
    $this->delete('http://localhost/admin/tenants/acme', ['confirm' => 'acme'])->assertRedirect('http://localhost/admin/login');
    expect(Tenant::query()->whereKey('acme')->exists())->toBeTrue();
});
