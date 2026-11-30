<?php

namespace App\Services\Reports;

use App\Enums\SaleStatus;
use App\Models\Sale;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Accounts receivable aging and summary: who owes what, and how late.
 * Days late are counted from the invoice due date (or sale date for cash terms) to the "as of" day.
 */
class ReceivablesReport
{
    public const BUCKETS = ['current' => 'Current', 'days_1_30' => '1–30 days', 'days_31_60' => '31–60 days', 'days_61_90' => '61–90 days', 'over_90' => 'Over 90 days'];

    public function aging(CarbonImmutable $asOf): ReportResult
    {
        $invoices = $this->openInvoices($asOf);
        $lastPayments = DB::table('payments')
            ->join('sales', fn ($join) => $join->on('sales.id', '=', 'payments.payable_id')->where('payments.payable_type', '=', 'sale'))
            ->where('payments.amount', '>', 0)
            ->whereIn('sales.customer_id', $invoices->pluck('customer_id')->unique())
            ->groupBy('sales.customer_id')
            ->selectRaw('sales.customer_id, MAX(payments.paid_at) as last_paid')
            ->pluck('last_paid', 'customer_id');

        $rows = [];

        foreach ($invoices->groupBy('customer_id') as $customerId => $customerInvoices) {
            /** @var Sale $first */
            $first = $customerInvoices->first();
            $balances = array_fill_keys(array_keys(self::BUCKETS), 0.0);

            foreach ($customerInvoices as $sale) {
                $balances[$this->bucket($sale, $asOf)] += (float) $sale->balance;
            }

            $rows[] = [
                'customer' => $first->customer->name ?? 'Unknown',
                'invoices' => $customerInvoices->count(),
                ...array_map(fn (float $amount): float => round($amount, 2), $balances),
                'total' => round(array_sum($balances), 2),
                'credit_limit' => (float) ($first->customer->credit_limit ?? 0) ?: null,
                'last_paid' => isset($lastPayments[$customerId]) ? CarbonImmutable::parse((string) $lastPayments[$customerId])->toDateString() : null,
            ];
        }

        usort($rows, fn (array $a, array $b): int => $b['total'] <=> $a['total']);

        $totals = $this->totals($asOf, $invoices);

        $columns = [ReportResult::column('customer', 'Customer'), ReportResult::column('invoices', 'Invoices', 'number')];

        foreach (self::BUCKETS as $key => $label) {
            $columns[] = ReportResult::column($key, $label, 'money');
        }

        $columns[] = ReportResult::column('total', 'Total', 'money');
        $columns[] = ReportResult::column('credit_limit', 'Credit limit', 'money');
        $columns[] = ReportResult::column('last_paid', 'Last paid', 'date');

        $totalRow = ['customer' => 'Total', 'invoices' => $invoices->count(), 'total' => $totals['total'], 'credit_limit' => null, 'last_paid' => null];

        foreach ($totals['buckets'] as $bucket) {
            $totalRow[$bucket['key']] = $bucket['amount'];
        }

        return (new ReportResult('Receivables aging', "Unpaid customer invoices as of {$asOf->toFormattedDateString()}, by days past due."))
            ->stat('Total receivable', $totals['total'])
            ->stat('Overdue', $totals['overdue'], 'money', $totals['total'] > 0 ? number_format($totals['overdue'] / $totals['total'] * 100, 1).'% of total' : null)
            ->stat('Customers with a balance', count($rows), 'number')
            ->chart('bar', ['Balance'], array_map(fn (array $bucket): array => ['label' => $bucket['label'], 'values' => [$bucket['amount']]], $totals['buckets']))
            ->table($columns, $rows, $totalRow);
    }

    /**
     * @param  Collection<int, Sale>|null  $invoices
     * @return array{total: float, overdue: float, buckets: list<array{key: string, label: string, amount: float}>}
     */
    public function totals(CarbonImmutable $asOf, ?Collection $invoices = null): array
    {
        $invoices ??= $this->openInvoices($asOf);
        $amounts = array_fill_keys(array_keys(self::BUCKETS), 0);

        foreach ($invoices as $sale) {
            $amounts[$this->bucket($sale, $asOf)] += Money::toCents($sale->balance);
        }

        $buckets = [];

        foreach (self::BUCKETS as $key => $label) {
            $buckets[] = ['key' => $key, 'label' => $label, 'amount' => $amounts[$key] / 100];
        }

        $total = array_sum($amounts) / 100;

        return ['total' => $total, 'overdue' => $total - $amounts['current'] / 100, 'buckets' => $buckets];
    }

    /**
     * @return Collection<int, Sale>
     */
    private function openInvoices(CarbonImmutable $asOf): Collection
    {
        return Sale::query()
            ->where('status', SaleStatus::Completed)
            ->where('balance', '>', 0)
            ->whereNotNull('customer_id')
            ->whereDate('sold_at', '<=', $asOf->toDateString())
            ->with('customer:id,name,credit_limit')
            ->get(['id', 'customer_id', 'sold_at', 'due_date', 'balance']);
    }

    private function bucket(Sale $sale, CarbonImmutable $asOf): string
    {
        $due = CarbonImmutable::parse(($sale->due_date ?? $sale->sold_at)->toDateString());
        $daysLate = (int) $due->diffInDays($asOf->startOfDay(), false);

        return match (true) {
            $daysLate <= 0 => 'current',
            $daysLate <= 30 => 'days_1_30',
            $daysLate <= 60 => 'days_31_60',
            $daysLate <= 90 => 'days_61_90',
            default => 'over_90',
        };
    }
}
