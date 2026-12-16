<?php

use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\Sale;
use App\Models\Warehouse;
use App\Services\OverwrittenDates;
use App\Services\SaleDateChangeService;
use App\Services\SaleService;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->travelTo(now()->setDate(2026, 12, 10)->setTime(9, 30));
    $this->warehouse = Warehouse::factory()->create();
    $this->manager = userWithRole(Role::Manager);
    $this->session = openSession($this->manager, $this->warehouse);
    $this->product = stockedProduct($this->warehouse, 10, ['price' => '100.00']);
});

/**
 * @param  array<string, mixed>  $data
 */
function cashSale(array $data = []): Sale
{
    $test = test();

    return app(SaleService::class)->create(
        ['items' => [['product_id' => $test->product->id, 'quantity' => 1]], 'payments' => [['method' => 'cash', 'amount' => 100]], ...$data],
        $test->manager, $test->warehouse, $test->session,
    );
}

/**
 * What the database did on an edit: change the date without the app knowing.
 */
function overwriteDate(string $table, int $id, string $column): void
{
    DB::table($table)->where('id', $id)->update([$column => '2026-12-15 18:00:00']);
}

it('only lists wrong dates unless told to apply', function () {
    $sale = cashSale();
    overwriteDate('sales', $sale->id, 'sold_at');

    $this->artisan('pulsar:repair-dates')
        ->expectsOutputToContain($sale->number)
        ->expectsOutputToContain('Nothing was changed.')
        ->assertSuccessful();

    expect($sale->refresh()->sold_at->toDateTimeString())->toBe('2026-12-15 18:00:00');
});

it('changes nothing when the correction is declined', function () {
    $sale = cashSale();
    overwriteDate('sales', $sale->id, 'sold_at');

    $this->artisan('pulsar:repair-dates --apply')->expectsConfirmation('Correct 1 date(s) of acme?', 'no')->assertSuccessful();

    expect($sale->refresh()->sold_at->toDateTimeString())->toBe('2026-12-15 18:00:00');
});

it('restores sale, payment and register dates and logs the correction', function () {
    $sale = cashSale();
    $payment = $sale->payments()->sole();
    overwriteDate('sales', $sale->id, 'sold_at');
    overwriteDate('payments', $payment->id, 'paid_at');
    overwriteDate('register_sessions', $this->session->id, 'opened_at');

    $this->artisan('pulsar:repair-dates --apply')->expectsConfirmation('Correct 3 date(s) of acme?', 'yes')->assertSuccessful();

    expect($sale->refresh()->sold_at->toDateTimeString())->toBe('2026-12-10 09:30:00')
        ->and($payment->refresh()->paid_at->toDateTimeString())->toBe('2026-12-10 09:30:00')
        ->and($this->session->refresh()->opened_at->toDateTimeString())->toBe('2026-12-10 09:30:00')
        ->and(AuditLog::query()->where('description', "Sale {$sale->number}: overwritten date repaired")->sole()->old_values)->toBe(['sold_at' => '2026-12-15 18:00:00'])
        ->and(app(OverwrittenDates::class)->find())->toBe([]);
});

it('keeps approved date changes and restores them when overwritten later', function () {
    $sale = cashSale();
    $service = app(SaleDateChangeService::class);
    $service->approve($service->request($sale, $this->manager, '2026-12-08', 'Rung up late'), $this->manager);
    $dates = app(OverwrittenDates::class);

    expect($dates->find())->toBe([]);

    overwriteDate('sales', $sale->id, 'sold_at');
    $dates->repair($dates->find());

    expect($sale->refresh()->sold_at->toDateTimeString())->toBe('2026-12-08 09:30:00');
});

it('falls back to the creation time when there is no log entry', function () {
    $sale = cashSale();
    AuditLog::query()->delete();
    overwriteDate('sales', $sale->id, 'sold_at');
    $dates = app(OverwrittenDates::class);

    expect($dates->find())->toHaveCount(1)->and($dates->repair($dates->find()))->toBe(1)
        ->and($sale->refresh()->sold_at->toDateTimeString())->toBe('2026-12-10 09:30:00');
});

it('leaves an offline sale without a log entry to be checked by hand', function () {
    $sale = cashSale(['client_uuid' => fake()->uuid(), 'sold_at' => '2026-12-09 15:00:00']);
    AuditLog::query()->delete();
    $dates = app(OverwrittenDates::class);

    expect($dates->find())->toBe([]);

    overwriteDate('sales', $sale->id, 'sold_at');
    $wrong = $dates->find();

    expect($wrong)->toHaveCount(1)->and($wrong[0]['correct'])->toBeNull()->and($dates->repair($wrong))->toBe(0);
});
