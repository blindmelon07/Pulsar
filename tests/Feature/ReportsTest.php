<?php

use App\Enums\PaymentMethod;
use App\Enums\RefundMode;
use App\Enums\Role;
use App\Models\Customer;
use App\Models\ExpenseCategory;
use App\Models\Product;
use App\Models\Sale;
use App\Models\Warehouse;
use App\Services\ExpenseService;
use App\Services\Reports\FinancialReports;
use App\Services\Reports\OperationsReports;
use App\Services\Reports\ReceivablesReport;
use App\Services\Reports\ReportBuilder;
use App\Services\Reports\ReportPeriod;
use App\Services\SaleService;
use Carbon\CarbonImmutable;

beforeEach(function () {
    $this->travelTo('2026-11-20 10:00:00');
    $this->manager = userWithRole(Role::Manager);
    $this->warehouse = Warehouse::factory()->create();
    $this->cola = stockedProduct($this->warehouse, 500, ['name' => 'Cola', 'price' => '100.00', 'cost' => '60.00']);
    $this->chips = stockedProduct($this->warehouse, 500, ['name' => 'Chips', 'price' => '50.00', 'cost' => '20.00']);
    $this->customer = Customer::factory()->create(['credit_limit' => 0, 'payment_terms_days' => 30]);
    $this->sales = app(SaleService::class);
    $this->period = new ReportPeriod(CarbonImmutable::parse('2026-11-01'), CarbonImmutable::parse('2026-11-30')->endOfDay());
});

/**
 * @param  array<string, mixed>  $data
 */
function sell(array $data): Sale
{
    $test = test();

    return $test->sales->create([...$data, 'payments' => $data['payments'] ?? [['method' => 'cash', 'amount' => '100000']]], $test->manager, $test->warehouse);
}

it('splits the order discount across lines so product totals add up to the invoice', function () {
    // 2 cola (200) + 4 chips (200) = 400, line discount 10% on cola (20) → 380, order discount 38 → 342 net
    sell([
        'items' => [
            ['product_id' => $this->cola->id, 'quantity' => 2, 'discount_type' => 'percent', 'discount_value' => '10'],
            ['product_id' => $this->chips->id, 'quantity' => 4],
        ],
        'order_discount_type' => 'flat',
        'order_discount_value' => '38',
        'delivery_fee' => '50',
    ]);

    $output = app(ReportBuilder::class)->run('sales', ['product'], ['net_sales', 'cost', 'gross_profit', 'margin', 'invoices'], $this->period);
    $byProduct = collect($output['rows'])->keyBy('d0');

    // cola line 180 × 342/380 = 162, chips 200 × 0.9 = 180
    expect($byProduct['Cola']['net_sales'])->toBe(162.0)
        ->and($byProduct['Chips']['net_sales'])->toBe(180.0)
        ->and($output['totals']['net_sales'])->toBe(342.0)
        ->and($output['totals']['cost'])->toBe(200.0)
        ->and($output['totals']['gross_profit'])->toBe(142.0)
        ->and($output['totals']['margin'])->toBe(41.52)
        ->and($output['totals']['invoices'])->toBe(1.0);
});

it('takes returns off and leaves voided sales out', function () {
    $kept = sell(['items' => [['product_id' => $this->cola->id, 'quantity' => 5]]]);
    $this->sales->processReturn($kept, [['sale_item_id' => $kept->items()->value('id'), 'quantity' => 2]], RefundMode::Cash, 'Damaged', $this->manager, null);
    $voided = sell(['items' => [['product_id' => $this->chips->id, 'quantity' => 10]]]);
    $this->sales->approveVoid($this->sales->requestVoid($voided, $this->manager, 'Mistake'), $this->manager);

    $totals = app(ReportBuilder::class)->run('sales', [], ['net_sales', 'cost', 'quantity'], $this->period)['totals'];

    expect($totals['net_sales'])->toBe(300.0)
        ->and($totals['cost'])->toBe(180.0)
        ->and($totals['quantity'])->toBe(3.0);
});

it('builds a profit and loss with other income and expenses by group', function () {
    sell(['items' => [['product_id' => $this->cola->id, 'quantity' => 10]], 'delivery_fee' => '150']);
    $fuel = ExpenseCategory::factory()->create(['report_group' => 'Selling and delivery']);
    $rent = ExpenseCategory::factory()->create(['report_group' => 'Operating']);
    $expenses = app(ExpenseService::class);
    foreach ([[$fuel, '120'], [$rent, '200']] as [$category, $amount]) {
        $expenses->create(['expense_category_id' => $category->id, 'expense_date' => '2026-11-15', 'payee' => null, 'description' => 'x', 'amount' => $amount, 'method' => 'cash', 'reference' => null, 'from_register' => false], $this->manager);
    }

    $rows = collect(app(FinancialReports::class)->profitAndLoss($this->period)->toArray()['tables'][0]['rows'])->keyBy('line');

    expect($rows['Net sales']['current'])->toBe(1000.0)
        ->and($rows['Cost of goods sold']['current'])->toBe(-600.0)
        ->and($rows['Gross profit']['current'])->toBe(400.0)
        ->and($rows['Delivery fees and surcharges']['current'])->toBe(150.0)
        ->and($rows['Expenses: Operating']['current'])->toBe(-200.0)
        ->and($rows['Total expenses']['current'])->toBe(-320.0)
        ->and($rows['Net income']['current'])->toBe(230.0);
});

it('ages receivables per customer and in total', function () {
    $this->travelTo('2026-08-01 10:00:00');
    sell(['customer_id' => $this->customer->id, 'items' => [['product_id' => $this->chips->id, 'quantity' => 2]], 'payments' => []]); // 100, due Aug 31
    $this->travelTo('2026-11-15 10:00:00');
    sell(['customer_id' => $this->customer->id, 'items' => [['product_id' => $this->chips->id, 'quantity' => 6]], 'payments' => []]); // 300, current

    $report = app(ReceivablesReport::class)->aging(CarbonImmutable::parse('2026-11-30'))->toArray();
    $row = $report['tables'][0]['rows'][0];

    expect($row['current'])->toBe(300.0)
        ->and($row['over_90'])->toBe(100.0)
        ->and($row['total'])->toBe(400.0)
        ->and($report['summary'][1]['value'])->toEqual(100.0);
});

it('groups payments by method in the report builder', function () {
    sell(['items' => [['product_id' => $this->cola->id, 'quantity' => 1]], 'payments' => [['method' => 'gcash', 'amount' => '100', 'reference' => 'G1']]]);
    sell(['items' => [['product_id' => $this->cola->id, 'quantity' => 2]], 'payments' => [['method' => 'cash', 'amount' => '200']]]);

    $rows = collect(app(ReportBuilder::class)->run('payments', ['method'], ['amount', 'count'], $this->period)['rows'])->keyBy('d0');

    expect($rows['Cash']['amount'])->toBe(200.0)
        ->and($rows['GCash']['amount'])->toBe(100.0);
});

it('rejects an unknown grouping in the builder', function () {
    $this->actingAs($this->manager)
        ->get(route('reports.builder', ['dataset' => 'sales', 'dimensions' => ['planet']]))
        ->assertSessionHasErrors('dimensions');
});

it('measures collection efficiency on invoices that fell due in the period', function () {
    $this->travelTo('2026-10-10 10:00:00');
    $invoice = sell(['customer_id' => $this->customer->id, 'items' => [['product_id' => $this->cola->id, 'quantity' => 4]], 'payments' => []]); // 400 due Nov 9
    $this->travelTo('2026-11-12 10:00:00');
    $this->sales->recordPayment($invoice, PaymentMethod::Cash, 300, null, $this->manager, null);

    $this->actingAs($this->manager)
        ->get(route('reports.collections', ['from' => '2026-11-01', 'to' => '2026-11-30']))
        ->assertInertia(fn ($page) => $page
            ->component('reports/show')
            ->where('report.summary.0.value', 400)
            ->where('report.summary.1.value', 300)
            ->where('report.summary.2.value', 75));
});

it('renders every report page for a manager', function (string $routeName) {
    sell(['customer_id' => $this->customer->id, 'items' => [['product_id' => $this->cola->id, 'quantity' => 1]], 'payments' => []]);

    $this->actingAs($this->manager)->get(route($routeName))->assertOk()->assertInertia(fn ($page) => $page->component('reports/show')->has('report.tables'));
})->with(['reports.sales', 'reports.profit-and-loss', 'reports.receivables', 'reports.daily', 'reports.inventory', 'reports.supplier-prices', 'reports.routes', 'reports.deliveries', 'reports.collections', 'reports.van-stock']);

it('renders the hub, the financial dashboard and the builder', function () {
    sell(['items' => [['product_id' => $this->cola->id, 'quantity' => 3]]]);

    $this->actingAs($this->manager)->get(route('reports.index'))->assertInertia(fn ($page) => $page->component('reports/index'));
    $this->actingAs($this->manager)->get(route('reports.financial'))->assertInertia(fn ($page) => $page->component('reports/financial')->where('kpis.0.value', 300)->has('salesTrend.points', 30));
    $this->actingAs($this->manager)
        ->get(route('reports.builder', ['dataset' => 'sales', 'dimensions' => ['category'], 'measures' => ['net_sales']]))
        ->assertInertia(fn ($page) => $page->component('reports/builder')->has('result.tables.0.rows'));
});

it('exports a report as CSV', function () {
    sell(['items' => [['product_id' => $this->cola->id, 'quantity' => 2]]]);

    $response = $this->actingAs($this->manager)->get(route('reports.sales', ['group' => 'product', 'export' => 'csv']));

    $response->assertOk()->assertDownload('sales.csv');
    expect($response->streamedContent())->toContain('Product,"Net sales"')->toContain('Cola,200');
});

it('keeps reports away from cashiers', function () {
    $this->actingAs(userWithRole(Role::Cashier))->get(route('reports.index'))->assertForbidden();
});

it('lists products that have no sale recently as slow movers', function () {
    Product::query()->whereKey($this->chips->id)->update(['reorder_level' => 0]);

    $rows = collect(app(OperationsReports::class)->inventory(null)->toArray()['tables'][0]['rows'])->keyBy('name');

    expect($rows['Chips']['status'])->toBe('Slow mover')
        ->and($rows['Chips']['value'])->toBe(10000.0);
});
