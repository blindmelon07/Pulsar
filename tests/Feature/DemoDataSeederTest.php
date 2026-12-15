<?php

use App\Enums\Role;
use App\Models\Product;
use App\Models\User;
use App\Models\Warehouse;
use Database\Seeders\DemoDataSeeder;
use Database\Seeders\StarterDataSeeder;
use Illuminate\Support\Facades\Hash;

it('adds demo data to a live business once, using its own admin and a random staff password', function () {
    $this->seed(StarterDataSeeder::class);
    userWithRole(Role::Admin);

    $this->seed(DemoDataSeeder::class);
    $this->seed(DemoDataSeeder::class);

    expect(Product::query()->count())->toBe(30)
        ->and(Warehouse::query()->where('code', 'WH-MAIN')->count())->toBe(1);

    $manager = User::query()->where('email', 'manager@pulsar.test')->sole();
    expect($manager->hasRole(Role::Manager->value))->toBeTrue()
        ->and(Hash::check('password', $manager->password))->toBeFalse();
});
