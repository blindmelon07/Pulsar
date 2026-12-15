<?php

use App\Enums\Role;
use App\Models\SuperAdmin;
use App\Models\Tenant;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;

beforeEach(function () {
    $this->useCentralContext();
    Mail::fake();
});

afterEach(function () {
    tenancy()->end();
    Tenant::query()->whereKeyNot('acme')->get()->each->delete();
});

it('seeds a super admin and a demo business with its own admin, and can run again', function () {
    $this->seed(DatabaseSeeder::class);
    $this->seed(DatabaseSeeder::class);

    $superAdmin = SuperAdmin::query()->where('email', 'superadmin@pulsar.test')->sole();
    expect(Hash::check('password', $superAdmin->password))->toBeTrue();

    $tenant = Tenant::query()->findOrFail('demo');
    expect($tenant->name)->toBe('Demo Store')
        ->and($tenant->domains()->pluck('domain')->all())->toBe(['demo']);

    $tenant->run(function (): void {
        $admin = User::query()->where('email', 'admin@pulsar.test')->sole();

        expect($admin->hasRole(Role::Admin->value))->toBeTrue()
            ->and(Hash::check('password', $admin->password))->toBeTrue();
    });
});

it('seeds only the super admin when business databases are made by hand', function () {
    config(['pulsar.tenant_databases' => 'manual']);

    $this->seed(DatabaseSeeder::class);

    expect(SuperAdmin::query()->where('email', 'superadmin@pulsar.test')->exists())->toBeTrue()
        ->and(Tenant::query()->whereKey('demo')->exists())->toBeFalse();
});
