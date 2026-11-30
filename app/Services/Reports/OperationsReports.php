<?php

namespace App\Services\Reports;

use App\Enums\PaymentMethod;
use App\Enums\SaleStatus;
use App\Enums\StockMovementType;
use App\Models\Expense;
use App\Models\Payment;
use App\Models\Product;
use App\Models\RegisterSession;
use App\Models\Sale;
use App\Models\SaleReturn;
use App\Models\SupplierProductPrice;
use App\Models\WarehouseStock;
use App\Services\RegisterSessionService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Day-to-day operational reports: the daily transactions sheet, inventory valuation and supplier price comparison.
 */
class OperationsReports
{
    public function __construct(private RegisterSessionService $sessions) {}

    /**
     * Everything that happened on one day: sales, money in by method, returns, expenses and register shifts.
     */
    public function daily(CarbonImmutable $day): ReportResult
    {
        [$start, $end] = [$day->startOfDay(), $day->endOfDay()];

        $sales = Sale::query()
            ->whereBetween('sold_at', [$start, $end])
            ->with(['customer:id,name', 'cashier:id,name'])
            ->orderBy('sold_at')
            ->get();
        $completed = $sales->where('status', SaleStatus::Completed);
        $payments = Payment::query()->whereBetween('paid_at', [$start, $end])->get(['method', 'amount', 'register_session_id']);
        $returns = SaleReturn::query()->whereBetween('created_at', [$start, $end])->with('sale:id,number')->get();
        $expenses = Expense::query()->whereDate('expense_date', $day->toDateString())->with('category:id,name')->get();
        $sessions = RegisterSession::query()
            ->where(fn ($query) => $query->whereBetween('opened_at', [$start, $end])->orWhereBetween('closed_at', [$start, $end]))
            ->with(['register:id,name', 'opener:id,name'])
            ->get();

        $byMethod = $payments->groupBy(fn (Payment $payment): string => $payment->method->value)
            ->map(fn (Collection $group, string $method): array => [
                'method' => PaymentMethod::from($method)->label(),
                'received' => round($group->filter(fn (Payment $payment): bool => (float) $payment->amount > 0)->sum(fn (Payment $payment): float => (float) $payment->amount), 2),
                'refunded' => round(-$group->filter(fn (Payment $payment): bool => (float) $payment->amount < 0)->sum(fn (Payment $payment): float => (float) $payment->amount), 2),
                'net' => round($group->sum(fn (Payment $payment): float => (float) $payment->amount), 2),
            ])
            ->values()
            ->all();

        $report = (new ReportResult('Daily transactions', $day->format('l, F j, Y')))
            ->stat('Sales', (float) $completed->sum(fn (Sale $sale): float => (float) $sale->amount_due), 'money', $completed->count().' invoice(s)')
            ->stat('Money received (net)', round($payments->sum(fn (Payment $payment): float => (float) $payment->amount), 2))
            ->stat('Returns', round($returns->sum(fn (SaleReturn $return): float => (float) $return->total), 2))
            ->stat('Expenses', round($expenses->sum(fn (Expense $expense): float => (float) $expense->amount), 2));

        $report->table([
            ReportResult::column('time', 'Time'),
            ReportResult::column('number', 'Invoice'),
            ReportResult::column('customer', 'Customer'),
            ReportResult::column('cashier', 'Cashier'),
            ReportResult::column('status', 'Status'),
            ReportResult::column('amount_due', 'Amount', 'money'),
            ReportResult::column('balance', 'Unpaid', 'money'),
        ], array_values($sales->map(fn (Sale $sale): array => [
            'time' => $sale->sold_at->format('H:i'),
            'number' => $sale->number,
            'customer' => $sale->customer->name ?? 'Walk-in',
            'cashier' => $sale->cashier->name,
            'status' => $sale->isVoided() ? 'Voided' : $sale->payment_status->label(),
            'amount_due' => (float) $sale->amount_due,
            'balance' => (float) $sale->balance,
        ])->all()), [
            'time' => 'Total', 'number' => null, 'customer' => null, 'cashier' => null, 'status' => null,
            'amount_due' => round($completed->sum(fn (Sale $sale): float => (float) $sale->amount_due), 2),
            'balance' => round($completed->sum(fn (Sale $sale): float => (float) $sale->balance), 2),
        ], 'Sales');

        $report->table([
            ReportResult::column('method', 'Method'),
            ReportResult::column('received', 'Received', 'money'),
            ReportResult::column('refunded', 'Refunded', 'money'),
            ReportResult::column('net', 'Net', 'money'),
        ], $byMethod, [
            'method' => 'Total',
            'received' => round(array_sum(array_column($byMethod, 'received')), 2),
            'refunded' => round(array_sum(array_column($byMethod, 'refunded')), 2),
            'net' => round(array_sum(array_column($byMethod, 'net')), 2),
        ], 'Money received by method');

        if ($returns->isNotEmpty()) {
            $report->table([
                ReportResult::column('number', 'Return'),
                ReportResult::column('sale', 'Invoice'),
                ReportResult::column('mode', 'Refund'),
                ReportResult::column('reason', 'Reason'),
                ReportResult::column('total', 'Amount', 'money'),
            ], array_values($returns->map(fn (SaleReturn $return): array => [
                'number' => $return->number,
                'sale' => $return->sale->number,
                'mode' => $return->refund_mode->label(),
                'reason' => $return->reason,
                'total' => (float) $return->total,
            ])->all()), null, 'Returns');
        }

        if ($expenses->isNotEmpty()) {
            $report->table([
                ReportResult::column('number', 'Expense'),
                ReportResult::column('category', 'Category'),
                ReportResult::column('description', 'Description'),
                ReportResult::column('amount', 'Amount', 'money'),
            ], array_values($expenses->map(fn (Expense $expense): array => [
                'number' => $expense->number,
                'category' => $expense->category->name,
                'description' => $expense->description,
                'amount' => (float) $expense->amount,
            ])->all()), null, 'Expenses');
        }

        if ($sessions->isNotEmpty()) {
            $report->table([
                ReportResult::column('register', 'Register'),
                ReportResult::column('cashier', 'Cashier'),
                ReportResult::column('expected', 'Expected cash', 'money'),
                ReportResult::column('counted', 'Counted', 'money'),
                ReportResult::column('variance', 'Variance', 'money'),
            ], array_values($sessions->map(fn (RegisterSession $session): array => [
                'register' => $session->register->name,
                'cashier' => $session->opener->name.($session->isOpen() ? ' (open)' : ''),
                'expected' => $session->isOpen() ? $this->sessions->expectedCashCents($session) / 100 : (float) $session->expected_cash,
                'counted' => $session->counted_cash !== null ? (float) $session->counted_cash : null,
                'variance' => $session->variance !== null ? (float) $session->variance : null,
            ])->all()), null, 'Register shifts');
        }

        return $report;
    }

    /**
     * On-hand stock valued at current cost, with low stock and slow movers flagged.
     */
    public function inventory(?int $warehouseId, int $slowDays = 60): ReportResult
    {
        $lastSold = DB::table('stock_movements')
            ->where('type', StockMovementType::Sale->value)
            ->when($warehouseId, fn ($query, int $warehouseId) => $query->where('warehouse_id', $warehouseId))
            ->groupBy('product_id')
            ->selectRaw('product_id, MAX(created_at) as last_sold')
            ->pluck('last_sold', 'product_id');

        $stocks = WarehouseStock::query()
            ->when($warehouseId, fn ($query, int $warehouseId) => $query->where('warehouse_id', $warehouseId))
            ->with(['product:id,sku,name,cost,reorder_level,category_id,unit_id,deleted_at', 'product.category:id,name', 'product.unit:id,abbreviation'])
            ->get()
            ->filter(fn (WarehouseStock $stock): bool => $stock->product->deleted_at === null)
            ->groupBy('product_id');

        $cutoff = CarbonImmutable::now()->subDays($slowDays);
        $rows = $stocks->map(function (Collection $productStocks, int|string $productId) use ($lastSold, $cutoff): array {
            /** @var Product $product */
            $product = $productStocks->first()->product;
            $quantity = round($productStocks->sum(fn (WarehouseStock $stock): float => (float) $stock->quantity), 3);
            $last = isset($lastSold[$productId]) ? CarbonImmutable::parse((string) $lastSold[$productId]) : null;
            $status = match (true) {
                $quantity <= 0 => 'Out of stock',
                (float) $product->reorder_level > 0 && $quantity <= (float) $product->reorder_level => 'Low',
                $last === null || $last->lt($cutoff) => 'Slow mover',
                default => 'OK',
            };

            return [
                'sku' => $product->sku,
                'name' => $product->name,
                'category' => $product->category->name ?? 'Uncategorized',
                'quantity' => $quantity,
                'unit' => $product->unit->abbreviation,
                'cost' => (float) $product->cost,
                'value' => round($quantity * (float) $product->cost, 2),
                'last_sold' => $last?->toDateString(),
                'status' => $status,
            ];
        })->sortByDesc('value')->values();

        $byCategory = $rows->groupBy('category')
            ->map(fn (Collection $group, string $category): array => ['category' => $category, 'products' => $group->count(), 'value' => round($group->sum('value'), 2)])
            ->sortByDesc('value')
            ->values();
        $totalValue = round($rows->sum('value'), 2);

        return (new ReportResult('Inventory valuation', "On-hand stock valued at current cost. Slow movers have had no sale in {$slowDays} days."))
            ->stat('Stock value', $totalValue)
            ->stat('Products in stock', $rows->filter(fn (array $row): bool => $row['quantity'] > 0)->count(), 'number')
            ->stat('Low or out of stock', $rows->filter(fn (array $row): bool => in_array($row['status'], ['Low', 'Out of stock'], true))->count(), 'number')
            ->stat('Slow movers', $rows->where('status', 'Slow mover')->count(), 'number', 'Value ₱'.number_format($rows->where('status', 'Slow mover')->sum('value'), 2))
            ->chart('bar', ['Stock value'], array_values($byCategory->map(fn (array $row): array => ['label' => $row['category'], 'values' => [$row['value']]])->all()))
            ->table([
                ReportResult::column('sku', 'SKU'),
                ReportResult::column('name', 'Product'),
                ReportResult::column('category', 'Category'),
                ReportResult::column('quantity', 'On hand', 'number'),
                ReportResult::column('unit', 'Unit'),
                ReportResult::column('cost', 'Unit cost', 'money'),
                ReportResult::column('value', 'Value', 'money'),
                ReportResult::column('last_sold', 'Last sold', 'date'),
                ReportResult::column('status', 'Status'),
            ], $rows->all(), ['sku' => 'Total', 'name' => null, 'category' => null, 'quantity' => null, 'unit' => null, 'cost' => null, 'value' => $totalValue, 'last_sold' => null, 'status' => null]);
    }

    /**
     * For each product and unit bought from suppliers: the cheapest and dearest last price, and the spread.
     */
    public function supplierPrices(): ReportResult
    {
        $rows = SupplierProductPrice::query()
            ->with(['supplier:id,name', 'product:id,sku,name,cost,unit_id', 'product.unit:id,abbreviation', 'productUnit.unit:id,abbreviation'])
            ->get()
            ->groupBy(fn (SupplierProductPrice $price): string => $price->product_id.'-'.($price->product_unit_id ?? 'base'))
            ->map(function (Collection $prices): array {
                $sorted = $prices->sortBy(fn (SupplierProductPrice $price): float => (float) $price->unit_cost)->values();
                /** @var SupplierProductPrice $cheapest */
                $cheapest = $sorted->first();
                /** @var SupplierProductPrice $dearest */
                $dearest = $sorted->last();
                $low = (float) $cheapest->unit_cost;
                $high = (float) $dearest->unit_cost;

                return [
                    'product' => $cheapest->product->name,
                    'unit' => $cheapest->productUnit?->unit->abbreviation ?? $cheapest->product->unit->abbreviation,
                    'suppliers' => $prices->count(),
                    'cheapest_supplier' => $cheapest->supplier->name,
                    'cheapest' => $low,
                    'dearest_supplier' => $prices->count() > 1 ? $dearest->supplier->name : null,
                    'dearest' => $prices->count() > 1 ? $high : null,
                    'spread' => $prices->count() > 1 && $low > 0 ? round(($high - $low) / $low * 100, 1) : null,
                    'last_bought' => $prices->max(fn (SupplierProductPrice $price): string => $price->last_purchased_on->toDateString()),
                ];
            })
            ->sortByDesc(fn (array $row): float => $row['spread'] ?? -1)
            ->values();

        $compared = $rows->filter(fn (array $row): bool => $row['suppliers'] > 1);

        return (new ReportResult('Supplier price comparison', 'Last price each supplier charged, per product and unit. Largest spread first.'))
            ->stat('Products priced', $rows->count(), 'number')
            ->stat('Bought from 2+ suppliers', $compared->count(), 'number')
            ->stat('Average spread', $compared->isNotEmpty() ? round($compared->avg('spread') ?? 0, 1) : null, 'percent')
            ->table([
                ReportResult::column('product', 'Product'),
                ReportResult::column('unit', 'Unit'),
                ReportResult::column('suppliers', 'Suppliers', 'number'),
                ReportResult::column('cheapest_supplier', 'Cheapest'),
                ReportResult::column('cheapest', 'Lowest price', 'money'),
                ReportResult::column('dearest_supplier', 'Dearest'),
                ReportResult::column('dearest', 'Highest price', 'money'),
                ReportResult::column('spread', 'Spread', 'percent'),
                ReportResult::column('last_bought', 'Last bought', 'date'),
            ], $rows->all());
    }
}
