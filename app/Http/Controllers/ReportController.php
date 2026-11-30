<?php

namespace App\Http\Controllers;

use App\Models\Warehouse;
use App\Services\Reports\DistributionReports;
use App\Services\Reports\FinancialReports;
use App\Services\Reports\OperationsReports;
use App\Services\Reports\ReceivablesReport;
use App\Services\Reports\ReportBuilder;
use App\Services\Reports\ReportPeriod;
use App\Services\Reports\ReportResult;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Every report renders through the generic reports/show page; add ?export=csv to download it.
 *
 * @phpstan-type Control array{name: string, type: 'period'|'date'|'select', label: string, options?: list<array{value: string, label: string}>, empty?: string}
 */
class ReportController extends Controller
{
    private const SALES_GROUPS = ['day' => 'Day', 'month' => 'Month', 'product' => 'Product', 'category' => 'Category', 'customer' => 'Customer', 'cashier' => 'Cashier', 'agent' => 'Agent', 'warehouse' => 'Warehouse'];

    public function index(): Response
    {
        return Inertia::render('reports/index');
    }

    public function financial(FinancialReports $reports): Response
    {
        return Inertia::render('reports/financial', $reports->dashboard());
    }

    public function sales(Request $request, ReportBuilder $builder): Response|StreamedResponse
    {
        $period = ReportPeriod::fromRequest($request);
        $group = $request->validate(['group' => ['nullable', Rule::in(array_keys(self::SALES_GROUPS))]])['group'] ?? 'day';
        $output = $builder->run('sales', [$group], ['net_sales', 'cost', 'gross_profit', 'margin', 'quantity', 'invoices'], $period);
        $totals = $output['totals'];
        $isTime = in_array($group, ['day', 'month'], true);

        $report = (new ReportResult('Sales', 'Net of line and order discounts and returns, before delivery fees. Grouped by '.Str::lower(self::SALES_GROUPS[$group]).'.'))
            ->stat('Net sales', $totals['net_sales'])
            ->stat('Gross profit', $totals['gross_profit'], 'money', $totals['margin'] !== null ? 'Margin '.number_format((float) $totals['margin'], 1).'%' : null)
            ->stat('Invoices', $totals['invoices'], 'number')
            ->stat('Average invoice', (float) $totals['invoices'] > 0 ? round((float) $totals['net_sales'] / (float) $totals['invoices'], 2) : null)
            ->chart(
                $isTime ? 'line' : 'bar',
                ['Net sales'],
                array_map(fn (array $row): array => ['label' => (string) $row['d0'], 'values' => [(float) $row['net_sales']]], $isTime ? $output['rows'] : array_slice($output['rows'], 0, 12)),
            )
            ->table($output['columns'], $output['rows'], $output['totals']);

        return $this->respond($request, $report, 'sales', [
            $this->periodControl(),
            ['name' => 'group', 'type' => 'select', 'label' => 'Group by', 'options' => $this->options(self::SALES_GROUPS)],
        ], [...$period->toArray(), 'group' => $group]);
    }

    public function profitLoss(Request $request, FinancialReports $reports): Response|StreamedResponse
    {
        $period = ReportPeriod::fromRequest($request);

        return $this->respond($request, $reports->profitAndLoss($period), 'profit-and-loss', [$this->periodControl()], $period->toArray());
    }

    public function receivables(Request $request, ReceivablesReport $receivables): Response|StreamedResponse
    {
        $asOf = $this->date($request, 'as_of');

        return $this->respond($request, $receivables->aging($asOf), 'receivables-aging', [
            ['name' => 'as_of', 'type' => 'date', 'label' => 'As of'],
        ], ['as_of' => $asOf->toDateString()]);
    }

    public function daily(Request $request, OperationsReports $reports): Response|StreamedResponse
    {
        $day = $this->date($request, 'date');

        return $this->respond($request, $reports->daily($day), 'daily-transactions-'.$day->toDateString(), [
            ['name' => 'date', 'type' => 'date', 'label' => 'Day'],
        ], ['date' => $day->toDateString()]);
    }

    public function inventory(Request $request, OperationsReports $reports): Response|StreamedResponse
    {
        $warehouse = $request->validate(['warehouse' => ['nullable', 'integer', Rule::exists('warehouses', 'id')]])['warehouse'] ?? null;

        return $this->respond($request, $reports->inventory($warehouse !== null ? (int) $warehouse : null), 'inventory-valuation', [
            [
                'name' => 'warehouse',
                'type' => 'select',
                'label' => 'Warehouse',
                'empty' => 'All warehouses',
                'options' => array_values(Warehouse::query()->orderBy('name')->get(['id', 'name'])->map(fn (Warehouse $warehouse): array => ['value' => (string) $warehouse->id, 'label' => $warehouse->name])->all()),
            ],
        ], ['warehouse' => $warehouse !== null ? (string) $warehouse : '']);
    }

    public function supplierPrices(Request $request, OperationsReports $reports): Response|StreamedResponse
    {
        return $this->respond($request, $reports->supplierPrices(), 'supplier-price-comparison', [], []);
    }

    public function routes(Request $request, DistributionReports $reports): Response|StreamedResponse
    {
        $period = ReportPeriod::fromRequest($request);

        return $this->respond($request, $reports->routes($period), 'route-performance', [$this->periodControl()], $period->toArray());
    }

    public function deliveries(Request $request, DistributionReports $reports): Response|StreamedResponse
    {
        $period = ReportPeriod::fromRequest($request);

        return $this->respond($request, $reports->deliveries($period), 'delivery-success', [$this->periodControl()], $period->toArray());
    }

    public function collections(Request $request, DistributionReports $reports): Response|StreamedResponse
    {
        $period = ReportPeriod::fromRequest($request);

        return $this->respond($request, $reports->collections($period), 'collection-efficiency', [$this->periodControl()], $period->toArray());
    }

    public function vanStock(Request $request, DistributionReports $reports): Response|StreamedResponse
    {
        $period = ReportPeriod::fromRequest($request);

        return $this->respond($request, $reports->vanStock($period), 'van-stock', [$this->periodControl()], $period->toArray());
    }

    /**
     * The custom report builder: any dataset, up to two groupings, any measures.
     */
    public function builder(Request $request, ReportBuilder $builder): Response|StreamedResponse
    {
        $catalogue = $builder->catalogue();
        $validated = $request->validate([
            'dataset' => ['nullable', Rule::in(array_column($catalogue, 'key'))],
            'dimensions' => ['nullable', 'array', 'max:2'],
            'dimensions.*' => ['string'],
            'measures' => ['nullable', 'array'],
            'measures.*' => ['string'],
        ]);

        $period = ReportPeriod::fromRequest($request);
        $datasetKey = $validated['dataset'] ?? null;
        $result = null;
        $selection = ['dataset' => $datasetKey, 'dimensions' => array_values($validated['dimensions'] ?? []), 'measures' => array_values($validated['measures'] ?? [])];

        if ($datasetKey !== null && $selection['dimensions'] !== []) {
            /** @var list<string> $dimensions */
            $dimensions = array_map('strval', $selection['dimensions']);
            /** @var list<string> $measures */
            $measures = array_map('strval', $selection['measures']);
            $output = $builder->run($datasetKey, $dimensions, $measures, $period);
            $dataset = collect($catalogue)->firstWhere('key', $datasetKey);
            $result = (new ReportResult((string) ($dataset['label'] ?? 'Report'), (string) ($dataset['description'] ?? '')))
                ->table($output['columns'], $output['rows'], $output['totals']);

            if ($request->string('export')->value() === 'csv') {
                return $result->toCsv("report-{$datasetKey}-{$period->from->toDateString()}-to-{$period->to->toDateString()}.csv");
            }
        }

        return Inertia::render('reports/builder', [
            'catalogue' => $catalogue,
            'selection' => $selection,
            'filters' => $period->toArray(),
            'result' => $result?->toArray(),
        ]);
    }

    /**
     * @param  list<Control>  $controls
     * @param  array<string, string>  $values
     */
    private function respond(Request $request, ReportResult $report, string $filename, array $controls, array $values): Response|StreamedResponse
    {
        if ($request->string('export')->value() === 'csv') {
            return $report->toCsv("{$filename}.csv");
        }

        return Inertia::render('reports/show', [
            'report' => $report->toArray(),
            'controls' => $controls,
            'values' => $values,
        ]);
    }

    /**
     * @return Control
     */
    private function periodControl(): array
    {
        return ['name' => 'period', 'type' => 'period', 'label' => 'Period'];
    }

    /**
     * @param  array<string, string>  $labels
     * @return list<array{value: string, label: string}>
     */
    private function options(array $labels): array
    {
        return array_map(fn (string $value, string $label): array => ['value' => $value, 'label' => $label], array_keys($labels), $labels);
    }

    private function date(Request $request, string $key): CarbonImmutable
    {
        $value = $request->validate([$key => ['nullable', 'date']])[$key] ?? null;

        return $value !== null ? CarbonImmutable::parse((string) $value) : CarbonImmutable::today();
    }
}
