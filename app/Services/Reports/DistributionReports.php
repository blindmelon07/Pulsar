<?php

namespace App\Services\Reports;

use App\Enums\DeliveryStatus;
use App\Enums\SaleStatus;
use App\Enums\StockMovementType;
use App\Enums\TripStatus;
use App\Enums\TripStopStatus;
use App\Enums\WarehouseType;
use App\Models\Agent;
use App\Models\Delivery;
use App\Models\DeliveryRoute;
use App\Models\Payment;
use App\Models\Sale;
use App\Models\Trip;
use App\Models\TripStop;
use App\Models\Warehouse;
use App\Models\WarehouseStock;
use App\Services\AgentPerformance;
use App\Services\RemittanceService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Route performance, delivery success, collection efficiency and van stock.
 */
class DistributionReports
{
    public function __construct(
        private AgentPerformance $performance,
        private RemittanceService $remittances,
    ) {}

    /**
     * Per route: completed trips, how many planned stops were visited, delivery outcomes,
     * and what the route's customers bought and paid in the period.
     */
    public function routes(ReportPeriod $period): ReportResult
    {
        $trips = Trip::query()
            ->where('status', TripStatus::Completed)
            ->whereNotNull('route_id')
            ->whereBetween('trip_date', [$period->from->toDateString(), $period->to->toDateString()])
            ->get(['id', 'route_id'])
            ->groupBy('route_id');

        $rows = DeliveryRoute::query()->with('stops:id,route_id,customer_id')->orderBy('code')->get()->map(function (DeliveryRoute $route) use ($trips, $period): array {
            $tripIds = ($trips[$route->id] ?? collect())->pluck('id');
            $stops = TripStop::query()->whereIn('trip_id', $tripIds)->get(['status']);
            $deliveries = Delivery::query()->whereIn('trip_id', $tripIds)->get(['status']);
            $customerIds = $route->stops->pluck('customer_id');
            $visited = $stops->where('status', TripStopStatus::Visited)->count();
            $delivered = $deliveries->where('status', DeliveryStatus::Delivered)->count();

            return [
                'route' => "{$route->code} {$route->name}",
                'trips' => $tripIds->count(),
                'stops' => $stops->count(),
                'visit_rate' => $stops->count() > 0 ? round($visited / $stops->count() * 100, 1) : null,
                'deliveries' => $deliveries->count(),
                'success_rate' => $deliveries->count() > 0 ? round($delivered / $deliveries->count() * 100, 1) : null,
                'sales' => $this->customerSales($customerIds, $period),
                'collections' => $this->customerCollections($customerIds, $period),
            ];
        })->sortByDesc('sales')->values();

        return (new ReportResult('Route performance', 'Completed trips by route, with sales and collections from the route\'s customers.'))
            ->stat('Completed trips', $rows->sum('trips'), 'number')
            ->stat('Stops visited', $rows->sum('stops') > 0 ? round($rows->sum(fn (array $row): float => ($row['visit_rate'] ?? 0) * $row['stops'] / 100) / $rows->sum('stops') * 100, 1) : null, 'percent')
            ->stat('Sales to route customers', round($rows->sum('sales'), 2))
            ->stat('Collected from route customers', round($rows->sum('collections'), 2))
            ->chart('bar', ['Sales'], array_values($rows->map(fn (array $row): array => ['label' => $row['route'], 'values' => [$row['sales']]])->all()))
            ->table([
                ReportResult::column('route', 'Route'),
                ReportResult::column('trips', 'Trips', 'number'),
                ReportResult::column('stops', 'Stops planned', 'number'),
                ReportResult::column('visit_rate', 'Visited', 'percent'),
                ReportResult::column('deliveries', 'Deliveries', 'number'),
                ReportResult::column('success_rate', 'Delivered in full', 'percent'),
                ReportResult::column('sales', 'Sales', 'money'),
                ReportResult::column('collections', 'Collections', 'money'),
            ], $rows->all());
    }

    /**
     * Delivery outcomes for completed trips, by day and by driver.
     */
    public function deliveries(ReportPeriod $period): ReportResult
    {
        $deliveries = Delivery::query()
            ->whereHas('trip', fn ($query) => $query->where('status', TripStatus::Completed)->whereBetween('trip_date', [$period->from->toDateString(), $period->to->toDateString()]))
            ->with('trip:id,trip_date,driver_id', 'trip.driver.user:id,name')
            ->get(['id', 'trip_id', 'status']);

        $outcome = fn (Collection $group): array => [
            'deliveries' => $group->count(),
            'delivered' => $group->where('status', DeliveryStatus::Delivered)->count(),
            'partial' => $group->where('status', DeliveryStatus::PartiallyDelivered)->count(),
            'failed' => $group->filter(fn (Delivery $delivery): bool => in_array($delivery->status, [DeliveryStatus::Failed, DeliveryStatus::Returned], true))->count(),
            'success_rate' => $group->count() > 0 ? round($group->where('status', DeliveryStatus::Delivered)->count() / $group->count() * 100, 1) : null,
        ];

        $byDriver = $deliveries->groupBy(fn (Delivery $delivery): string => $delivery->trip?->driver?->user->name ?? 'No driver')
            ->map(fn (Collection $group, string $driver): array => ['driver' => $driver, ...$outcome($group)])
            ->sortByDesc('deliveries')
            ->values();

        $byDay = $deliveries->groupBy(fn (Delivery $delivery): string => $delivery->trip?->trip_date->toDateString() ?? '')
            ->sortKeys()
            ->map(fn (Collection $group, string $day): array => ['label' => CarbonImmutable::parse($day)->format('M j'), 'values' => [(float) ($outcome($group)['success_rate'] ?? 0)]])
            ->values();

        $overall = $outcome($deliveries);

        return (new ReportResult('Delivery success', 'Outcomes of deliveries on completed trips. "Delivered in full" excludes partial deliveries.'))
            ->stat('Deliveries', $overall['deliveries'], 'number')
            ->stat('Delivered in full', $overall['success_rate'], 'percent')
            ->stat('Partial', $overall['partial'], 'number')
            ->stat('Failed or returned', $overall['failed'], 'number')
            ->chart('line', ['Delivered in full'], $byDay->all(), 'percent')
            ->table([
                ReportResult::column('driver', 'Driver'),
                ReportResult::column('deliveries', 'Deliveries', 'number'),
                ReportResult::column('delivered', 'Delivered', 'number'),
                ReportResult::column('partial', 'Partial', 'number'),
                ReportResult::column('failed', 'Failed', 'number'),
                ReportResult::column('success_rate', 'Success rate', 'percent'),
            ], $byDriver->all(), ['driver' => 'All drivers', ...$overall]);
    }

    /**
     * Collection efficiency: of what fell due in the period, how much has been collected.
     * Plus each collector's field collections against target.
     */
    public function collections(ReportPeriod $period): ReportResult
    {
        $dueInvoices = Sale::query()
            ->where('status', SaleStatus::Completed)
            ->whereNotNull('customer_id')
            ->whereBetween('due_date', [$period->from->toDateString(), $period->to->toDateString()])
            ->get(['id', 'amount_due', 'returned_total', 'balance']);
        $due = round($dueInvoices->sum(fn (Sale $sale): float => (float) $sale->amount_due - (float) $sale->returned_total), 2);
        $outstanding = round($dueInvoices->sum(fn (Sale $sale): float => (float) $sale->balance), 2);
        $collected = round($due - $outstanding, 2);

        $month = $period->to->startOfMonth();
        $agents = Agent::query()->where('is_collector', true)->with('user:id,name')->get()->map(function (Agent $agent) use ($period, $month): array {
            $payments = Payment::query()
                ->where('user_id', $agent->user_id)
                ->whereNull('register_session_id')
                ->whereBetween('paid_at', [$period->from, $period->to])
                ->get(['amount', 'or_number']);
            $target = (float) $this->performance->forMonth($agent, $month)['collection_target'];
            $amount = round($payments->sum(fn (Payment $payment): float => (float) $payment->amount), 2);

            return [
                'agent' => "{$agent->user->name} ({$agent->code})",
                'receipts' => $payments->pluck('or_number')->filter()->unique()->count(),
                'collected' => $amount,
                'target' => $target ?: null,
                'achievement' => $target > 0 ? round($amount / $target * 100, 1) : null,
                'unremitted' => (float) $this->remittances->pending($agent)['cash'],
            ];
        })->sortByDesc('collected')->values();

        return (new ReportResult('Collection efficiency', 'Invoices that fell due in the period and how much of them has been paid. Targets are for the month the period ends in.'))
            ->stat('Fell due', $due)
            ->stat('Collected', $collected)
            ->stat('Efficiency', $due > 0 ? round($collected / $due * 100, 1) : null, 'percent')
            ->stat('Still outstanding', $outstanding)
            ->table([
                ReportResult::column('agent', 'Collector'),
                ReportResult::column('receipts', 'Receipts (OR)', 'number'),
                ReportResult::column('collected', 'Collected', 'money'),
                ReportResult::column('target', 'Monthly target', 'money'),
                ReportResult::column('achievement', 'Of target', 'percent'),
                ReportResult::column('unremitted', 'Cash not yet remitted', 'money'),
            ], $agents->all(), null, 'Field collections by collector');
    }

    /**
     * Stock on each van, and what was sold from and loaded onto it in the period.
     */
    public function vanStock(ReportPeriod $period): ReportResult
    {
        $vans = Warehouse::query()->where('type', WarehouseType::Van)->with('vehicle:id,plate_number')->orderBy('name')->get();
        $report = new ReportResult('Van stock', 'What each van carries now, valued at cost, with sales from and loads onto the van in the period.');
        $totalValue = 0.0;

        foreach ($vans as $van) {
            $stocks = WarehouseStock::query()->where('warehouse_id', $van->id)->where('quantity', '!=', 0)->with('product:id,sku,name,cost')->get();
            $movements = DB::table('stock_movements')
                ->where('warehouse_id', $van->id)
                ->whereBetween('created_at', [$period->from, $period->to])
                ->groupBy('product_id')
                ->selectRaw('product_id, SUM(CASE WHEN type = ? THEN -quantity ELSE 0 END) as sold, SUM(CASE WHEN type = ? THEN quantity ELSE 0 END) as loaded', [StockMovementType::Sale->value, StockMovementType::TransferIn->value])
                ->get()
                ->keyBy('product_id');

            $rows = $stocks->map(fn (WarehouseStock $stock): array => [
                'sku' => $stock->product->sku,
                'product' => $stock->product->name,
                'quantity' => (float) $stock->quantity,
                'value' => round((float) $stock->quantity * (float) $stock->product->cost, 2),
                'loaded' => (float) ($movements[$stock->product_id]->loaded ?? 0),
                'sold' => (float) ($movements[$stock->product_id]->sold ?? 0),
            ])->sortByDesc('value')->values();

            $value = round($rows->sum('value'), 2);
            $totalValue += $value;

            $report->table([
                ReportResult::column('sku', 'SKU'),
                ReportResult::column('product', 'Product'),
                ReportResult::column('quantity', 'On van', 'number'),
                ReportResult::column('value', 'Value', 'money'),
                ReportResult::column('loaded', 'Loaded in period', 'number'),
                ReportResult::column('sold', 'Sold in period', 'number'),
            ], $rows->all(), ['sku' => 'Total', 'product' => null, 'quantity' => null, 'value' => $value, 'loaded' => null, 'sold' => null], $van->name.($van->vehicle ? " ({$van->vehicle->plate_number})" : ''));
        }

        return $report->stat('Vans', $vans->count(), 'number')->stat('Stock on vans', round($totalValue, 2));
    }

    /**
     * @param  Collection<int, int>  $customerIds
     */
    private function customerSales(Collection $customerIds, ReportPeriod $period): float
    {
        return round((float) Sale::query()
            ->where('status', SaleStatus::Completed)
            ->whereIn('customer_id', $customerIds)
            ->whereBetween('sold_at', [$period->from, $period->to])
            ->sum(DB::raw('amount_due - returned_total')), 2);
    }

    /**
     * @param  Collection<int, int>  $customerIds
     */
    private function customerCollections(Collection $customerIds, ReportPeriod $period): float
    {
        return round((float) DB::table('payments')
            ->join('sales', fn ($join) => $join->on('sales.id', '=', 'payments.payable_id')->where('payments.payable_type', '=', 'sale'))
            ->whereIn('sales.customer_id', $customerIds)
            ->whereBetween('payments.paid_at', [$period->from, $period->to])
            ->sum('payments.amount'), 2);
    }
}
