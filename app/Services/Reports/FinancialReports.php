<?php

namespace App\Services\Reports;

use App\Enums\ChequeStatus;
use App\Enums\PurchaseOrderStatus;
use App\Enums\SaleStatus;
use App\Models\Cheque;
use App\Models\PurchaseOrder;
use App\Models\RegisterSession;
use App\Models\Sale;
use App\Services\RegisterSessionService;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Profit and loss, and the financial dashboard.
 *
 * Revenue and cost of goods are dated by the sale; a later return reduces the sale it came from.
 * Cost of goods uses the cost recorded on each sale line when it was sold.
 *
 * @phpstan-type PnlFigures array{net_sales: float, cost: float, other_income: float, expenses: array<string, float>}
 */
class FinancialReports
{
    public function __construct(
        private ReportBuilder $builder,
        private ReceivablesReport $receivables,
        private RegisterSessionService $sessions,
    ) {}

    public function profitAndLoss(ReportPeriod $period): ReportResult
    {
        $current = $this->pnlFigures($period);
        $previousPeriod = $period->previous();
        $previous = $this->pnlFigures($previousPeriod);

        $line = fn (string $label, float $now, float $before, string $kind = 'line'): array => [
            'line' => $label,
            'kind' => $kind,
            'current' => round($now, 2),
            'previous' => round($before, 2),
            'change' => $before != 0.0 ? round(($now - $before) / abs($before) * 100, 1) : null,
        ];

        $groups = array_values(array_unique([...array_keys($current['expenses']), ...array_keys($previous['expenses'])]));
        sort($groups);
        $totalExpenses = array_sum($current['expenses']);
        $previousExpenses = array_sum($previous['expenses']);
        $grossProfit = $current['net_sales'] - $current['cost'];
        $previousGross = $previous['net_sales'] - $previous['cost'];
        $netIncome = $grossProfit + $current['other_income'] - $totalExpenses;
        $previousNet = $previousGross + $previous['other_income'] - $previousExpenses;

        $rows = [
            $line('Net sales', $current['net_sales'], $previous['net_sales']),
            $line('Cost of goods sold', -$current['cost'], -$previous['cost']),
            $line('Gross profit', $grossProfit, $previousGross, 'subtotal'),
            $line('Delivery fees and surcharges', $current['other_income'], $previous['other_income']),
            ...array_map(fn (string $group): array => $line("Expenses: {$group}", -($current['expenses'][$group] ?? 0), -($previous['expenses'][$group] ?? 0)), $groups),
            $line('Total expenses', -$totalExpenses, -$previousExpenses, 'subtotal'),
            $line('Net income', $netIncome, $previousNet, 'total'),
        ];

        $report = new ReportResult('Profit and loss', "{$period->from->toFormattedDateString()} to {$period->to->toFormattedDateString()}, compared with the previous ".((int) $period->from->diffInDays($period->to->startOfDay()) + 1).' days.');

        return $report
            ->stat('Net sales', $current['net_sales'])
            ->stat('Gross profit', $grossProfit, 'money', $current['net_sales'] > 0 ? 'Margin '.number_format($grossProfit / $current['net_sales'] * 100, 1).'%' : null)
            ->stat('Expenses', $totalExpenses)
            ->stat('Net income', $netIncome)
            ->table([
                ReportResult::column('line', 'Line'),
                ReportResult::column('current', 'This period', 'money'),
                ReportResult::column('previous', 'Previous period', 'money'),
                ReportResult::column('change', 'Change', 'percent'),
            ], $rows);
    }

    /**
     * Headline numbers for the owner: sales, profit, money owed both ways and cash on hand.
     *
     * @return array<string, mixed>
     */
    public function dashboard(): array
    {
        $today = new ReportPeriod(CarbonImmutable::now()->startOfDay(), CarbonImmutable::now()->endOfDay());
        $month = new ReportPeriod(CarbonImmutable::now()->startOfMonth(), CarbonImmutable::now()->endOfDay());
        $last30 = new ReportPeriod(CarbonImmutable::now()->subDays(29)->startOfDay(), CarbonImmutable::now()->endOfDay());
        $todaySales = $this->builder->run('sales', [], ['net_sales'], $today)['totals'];
        $monthSales = $this->builder->run('sales', [], ['net_sales', 'gross_profit'], $month)['totals'];
        $daily = collect($this->builder->run('sales', ['day'], ['net_sales'], $last30)['rows'])->keyBy('d0');
        $aging = $this->receivables->totals(CarbonImmutable::now());

        $points = [];

        for ($day = $last30->from; $day->lte($last30->to); $day = $day->addDay()) {
            $key = $day->toDateString();
            $points[] = ['label' => $day->format('M j'), 'values' => [(float) ($daily[$key]['net_sales'] ?? 0)]];
        }

        $openCash = RegisterSession::query()->open()->get()->sum(fn (RegisterSession $session): int => $this->sessions->expectedCashCents($session));

        return [
            'kpis' => [
                ['label' => 'Sales today', 'value' => (float) $todaySales['net_sales'], 'type' => 'money'],
                ['label' => 'Sales this month', 'value' => (float) $monthSales['net_sales'], 'type' => 'money'],
                [
                    'label' => 'Gross profit this month',
                    'value' => (float) $monthSales['gross_profit'],
                    'type' => 'money',
                    'hint' => (float) $monthSales['net_sales'] > 0 ? 'Margin '.number_format((float) $monthSales['gross_profit'] / (float) $monthSales['net_sales'] * 100, 1).'%' : null,
                ],
                ['label' => 'Customers owe', 'value' => $aging['total'], 'type' => 'money', 'hint' => 'Overdue ₱'.number_format($aging['overdue'], 2)],
                ['label' => 'We owe suppliers', 'value' => $this->payables(), 'type' => 'money'],
                ['label' => 'Cash in open drawers', 'value' => Money::fromCents($openCash), 'type' => 'money'],
                ['label' => 'Cheques on hand', 'value' => (float) Cheque::query()->where('status', ChequeStatus::Pending)->sum('amount'), 'type' => 'money'],
            ],
            'salesTrend' => ['type' => 'line', 'series' => ['Net sales'], 'value_type' => 'money', 'points' => $points],
            'topProducts' => array_slice($this->builder->run('sales', ['product'], ['gross_profit', 'net_sales', 'margin'], $month, 5)['rows'], 0, 5),
            'expenseGroups' => $this->builder->run('expenses', ['report_group'], ['amount'], $month)['rows'],
            'aging' => $aging['buckets'],
        ];
    }

    private function payables(): float
    {
        return (float) PurchaseOrder::query()
            ->where('status', '!=', PurchaseOrderStatus::Cancelled)
            ->where('balance', '>', 0)
            ->sum('balance');
    }

    /**
     * @return PnlFigures
     */
    private function pnlFigures(ReportPeriod $period): array
    {
        $sales = $this->builder->run('sales', [], ['net_sales', 'cost'], $period)['totals'];

        $otherIncome = (float) Sale::query()
            ->where('status', SaleStatus::Completed)
            ->whereBetween('sold_at', [$period->from, $period->to])
            ->sum(DB::raw('delivery_fee + surcharge + service_charge'));

        $expenses = [];

        foreach ($this->builder->run('expenses', ['report_group'], ['amount'], $period)['rows'] as $row) {
            $expenses[(string) $row['d0']] = (float) $row['amount'];
        }

        return [
            'net_sales' => (float) $sales['net_sales'],
            'cost' => (float) $sales['cost'],
            'other_income' => $otherIncome,
            'expenses' => $expenses,
        ];
    }
}
