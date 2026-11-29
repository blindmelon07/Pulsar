<?php

use App\Enums\Role;
use App\Enums\StockMovementType;
use App\Models\CashRegister;
use App\Models\Product;
use App\Models\RegisterSession;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\RegisterSessionService;
use App\Services\StockLedger;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role as SpatieRole;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind different classes or traits.
|
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

/**
 * Create an active user holding one of the built-in roles, seeding roles and permissions on first use.
 */
function userWithRole(Role $role): User
{
    if (! SpatieRole::query()->where('name', $role->value)->exists()) {
        (new RolesAndPermissionsSeeder)->run();
    }

    return User::factory()->create()->assignRole($role->value);
}

/**
 * Create a product with opening stock in the given warehouse.
 *
 * @param  array<string, mixed>  $attributes
 */
function stockedProduct(Warehouse $warehouse, int|float $quantity = 100, array $attributes = []): Product
{
    $product = Product::factory()->create(['cost' => '60.00', 'price' => '100.00', ...$attributes]);
    app(StockLedger::class)->record($warehouse, $product, StockMovementType::OpeningBalance, $quantity);

    return $product;
}

/**
 * Open a register session for the user on a register attached to the warehouse.
 */
function openSession(User $user, Warehouse $warehouse, int|float $openingFloat = 1000): RegisterSession
{
    return app(RegisterSessionService::class)->open(
        CashRegister::factory()->create(['warehouse_id' => $warehouse->id]),
        $user,
        $openingFloat,
    );
}
