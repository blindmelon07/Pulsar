<?php

namespace App\Services\Reports;

use App\Enums\PaymentMethod;
use App\Enums\SaleStatus;
use App\Enums\StockMovementType;
use Closure;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Group-by reporting over a fixed set of datasets: pick up to two dimensions and any measures.
 * Powers the sales report and the custom report builder.
 *
 * Sales revenue is per line, net of line discounts, the line's share of the order discount and returns,
 * so per-product totals add up exactly to invoice totals (before delivery fees and surcharges).
 *
 * @phpstan-import-type Column from ReportResult
 * @phpstan-import-type Row from ReportResult
 * @phpstan-import-type ColumnType from ReportResult
 *
 * @phpstan-type Dimension array{label: string, select: literal-string, time?: bool, labels?: Closure(string): string}
 * @phpstan-type Measure array{label: string, select?: literal-string, type: ColumnType, derive?: Closure(array<string, mixed>): (float|null)}
 * @phpstan-type Dataset array{label: string, description: string, base: Closure(ReportPeriod): Builder, dimensions: array<string, Dimension>, measures: array<literal-string, Measure>}
 * @phpstan-type Output array{columns: list<Column>, rows: list<Row>, totals: Row}
 */
class ReportBuilder
{
    private const NET_SALES = '(1.0 * si.line_total * COALESCE((1.0 * s.subtotal - s.discount_total) / NULLIF(1.0 * s.subtotal - ld.line_discounts, 0), 1) * (si.quantity - si.returned_quantity) / si.quantity)';

    private const COST = '(1.0 * si.unit_cost * (si.quantity - si.returned_quantity))';

    /**
     * Catalogue of datasets for the builder UI (labels only).
     *
     * @return list<array{key: string, label: string, description: string, dimensions: list<array{key: string, label: string}>, measures: list<array{key: string, label: string}>}>
     */
    public function catalogue(): array
    {
        $catalogue = [];

        foreach ($this->datasets() as $key => $dataset) {
            $catalogue[] = [
                'key' => $key,
                'label' => $dataset['label'],
                'description' => $dataset['description'],
                'dimensions' => array_map(fn (string $dimension, array $definition): array => ['key' => $dimension, 'label' => $definition['label']], array_keys($dataset['dimensions']), $dataset['dimensions']),
                'measures' => array_map(fn (string $measure, array $definition): array => ['key' => $measure, 'label' => $definition['label']], array_keys($dataset['measures']), $dataset['measures']),
            ];
        }

        return $catalogue;
    }

    /**
     * @param  list<string>  $dimensions  at most two
     * @param  list<string>  $measures
     * @return Output
     */
    public function run(string $datasetKey, array $dimensions, array $measures, ReportPeriod $period, int $limit = 500): array
    {
        $dataset = $this->datasets()[$datasetKey] ?? throw ValidationException::withMessages(['dataset' => 'Unknown dataset.']);
        $dimensions = array_values(array_unique(array_slice($dimensions, 0, 2)));
        $measures = array_values(array_unique($measures)) ?: array_slice(array_keys($dataset['measures']), 0, 1);

        foreach ($dimensions as $dimension) {
            if (! isset($dataset['dimensions'][$dimension])) {
                throw ValidationException::withMessages(['dimensions' => "Unknown grouping \"{$dimension}\"."]);
            }
        }

        foreach ($measures as $measure) {
            if (! isset($dataset['measures'][$measure])) {
                throw ValidationException::withMessages(['measures' => "Unknown measure \"{$measure}\"."]);
            }
        }

        $grouped = ($dataset['base'])($period);
        $totalsQuery = ($dataset['base'])($period);

        foreach ($dimensions as $index => $dimension) {
            $expression = $dataset['dimensions'][$dimension]['select'];
            $alias = $index === 0 ? 'd0' : 'd1';
            $grouped->selectRaw("{$expression} as {$alias}")->groupByRaw($expression);
        }

        // Aliases come from the dataset's own keys (never from the request), so the SQL stays literal.
        $selected = [...$measures, ...$this->derivationInputs($dataset, $measures)];

        foreach ($dataset['measures'] as $key => $definition) {
            if (isset($definition['select']) && in_array($key, $selected, true)) {
                $grouped->selectRaw("{$definition['select']} as {$key}");
                $totalsQuery->selectRaw("{$definition['select']} as {$key}");
            }
        }

        $firstDimension = $dimensions[0] ?? null;
        $sortMeasure = collect($measures)->first(fn (string $measure): bool => isset($dataset['measures'][$measure]['select']));

        if ($firstDimension !== null && ($dataset['dimensions'][$firstDimension]['time'] ?? false)) {
            $grouped->orderBy('d0');
        } elseif ($sortMeasure !== null) {
            $grouped->orderByDesc($sortMeasure);
        }

        $rows = $dimensions === [] ? [] : $grouped->limit($limit)->get()->map(fn (object $row): array => (array) $row)->all();
        $totals = (array) ($totalsQuery->first() ?? []);

        $columns = [];

        foreach ($dimensions as $index => $dimension) {
            $columns[] = ReportResult::column("d{$index}", $dataset['dimensions'][$dimension]['label']);
        }

        foreach ($measures as $measure) {
            $columns[] = ReportResult::column($measure, $dataset['measures'][$measure]['label'], $dataset['measures'][$measure]['type']);
        }

        $shape = function (array $raw, bool $isTotal) use ($dataset, $dimensions, $measures): array {
            $row = [];

            foreach ($dimensions as $index => $dimension) {
                $value = (string) ($raw["d{$index}"] ?? '');
                $labeler = $dataset['dimensions'][$dimension]['labels'] ?? null;
                $row["d{$index}"] = $isTotal ? ($index === 0 ? 'Total' : '') : ($labeler !== null ? $labeler($value) : ($value === '' ? '—' : $value));
            }

            foreach ($measures as $measure) {
                $definition = $dataset['measures'][$measure];
                $value = isset($definition['derive']) ? ($definition['derive'])($raw) : ($raw[$measure] ?? 0);
                $row[$measure] = $value === null ? null : round((float) $value, $definition['type'] === 'number' ? 3 : 2);
            }

            return $row;
        };

        return [
            'columns' => $columns,
            'rows' => array_values(array_map(fn (array $raw): array => $shape($raw, false), $rows)),
            'totals' => $shape($totals, true),
        ];
    }

    /**
     * Derived measures read other measures; make sure those are selected too.
     *
     * @param  Dataset  $dataset
     * @param  list<string>  $measures
     * @return list<string>
     */
    private function derivationInputs(array $dataset, array $measures): array
    {
        return in_array('margin', $measures, true) && isset($dataset['measures']['net_sales']) ? ['net_sales', 'gross_profit'] : [];
    }

    /**
     * @return array<string, Dataset>
     */
    private function datasets(): array
    {
        return [
            'sales' => [
                'label' => 'Sales',
                'description' => 'Sold lines on completed invoices, net of discounts and returns.',
                'base' => fn (ReportPeriod $period): Builder => DB::table('sale_items as si')
                    ->join('sales as s', 's.id', '=', 'si.sale_id')
                    ->joinSub(DB::table('sale_items')->selectRaw('sale_id, SUM(discount_amount) as line_discounts')->groupBy('sale_id'), 'ld', 'ld.sale_id', '=', 's.id')
                    ->join('products as p', 'p.id', '=', 'si.product_id')
                    ->leftJoin('categories as c', 'c.id', '=', 'p.category_id')
                    ->leftJoin('customers as cu', 'cu.id', '=', 's.customer_id')
                    ->join('users as u', 'u.id', '=', 's.user_id')
                    ->leftJoin('agents as ag', 'ag.id', '=', 's.agent_id')
                    ->leftJoin('users as au', 'au.id', '=', 'ag.user_id')
                    ->join('warehouses as w', 'w.id', '=', 's.warehouse_id')
                    ->where('s.status', SaleStatus::Completed->value)
                    ->whereBetween('s.sold_at', [$period->from, $period->to]),
                'dimensions' => [
                    'day' => ['label' => 'Day', 'select' => SqlDate::day('s.sold_at'), 'time' => true],
                    'month' => ['label' => 'Month', 'select' => SqlDate::month('s.sold_at'), 'time' => true],
                    'product' => ['label' => 'Product', 'select' => 'p.name'],
                    'category' => ['label' => 'Category', 'select' => "COALESCE(c.name, 'Uncategorized')"],
                    'customer' => ['label' => 'Customer', 'select' => "COALESCE(cu.name, 'Walk-in')"],
                    'cashier' => ['label' => 'Cashier', 'select' => 'u.name'],
                    'agent' => ['label' => 'Agent', 'select' => "COALESCE(au.name, 'No agent')"],
                    'warehouse' => ['label' => 'Warehouse', 'select' => 'w.name'],
                ],
                'measures' => [
                    'net_sales' => ['label' => 'Net sales', 'select' => 'SUM('.self::NET_SALES.')', 'type' => 'money'],
                    'cost' => ['label' => 'Cost of goods', 'select' => 'SUM('.self::COST.')', 'type' => 'money'],
                    'gross_profit' => ['label' => 'Gross profit', 'select' => 'SUM('.self::NET_SALES.' - '.self::COST.')', 'type' => 'money'],
                    'margin' => ['label' => 'Margin', 'type' => 'percent', 'derive' => fn (array $row): ?float => (float) ($row['net_sales'] ?? 0) > 0 ? (float) $row['gross_profit'] / (float) $row['net_sales'] * 100 : null],
                    'quantity' => ['label' => 'Qty (base units)', 'select' => 'SUM((si.quantity - si.returned_quantity) * si.conversion_factor)', 'type' => 'number'],
                    'invoices' => ['label' => 'Invoices', 'select' => 'COUNT(DISTINCT s.id)', 'type' => 'number'],
                ],
            ],
            'payments' => [
                'label' => 'Payments',
                'description' => 'Money received and refunded (refunds are negative), at registers and in the field.',
                'base' => fn (ReportPeriod $period): Builder => DB::table('payments as pm')
                    ->leftJoin('sales as s', fn ($join) => $join->on('s.id', '=', 'pm.payable_id')->where('pm.payable_type', '=', 'sale'))
                    ->leftJoin('customers as cu', 'cu.id', '=', 's.customer_id')
                    ->join('users as u', 'u.id', '=', 'pm.user_id')
                    ->whereBetween('pm.paid_at', [$period->from, $period->to]),
                'dimensions' => [
                    'day' => ['label' => 'Day', 'select' => SqlDate::day('pm.paid_at'), 'time' => true],
                    'month' => ['label' => 'Month', 'select' => SqlDate::month('pm.paid_at'), 'time' => true],
                    'method' => ['label' => 'Method', 'select' => 'pm.method', 'labels' => fn (string $value): string => PaymentMethod::tryFrom($value)?->label() ?? $value],
                    'received_by' => ['label' => 'Received by', 'select' => 'u.name'],
                    'customer' => ['label' => 'Customer', 'select' => "COALESCE(cu.name, 'Walk-in')"],
                    'channel' => ['label' => 'Where', 'select' => "CASE WHEN pm.register_session_id IS NOT NULL THEN 'Register' ELSE 'Field / office' END"],
                ],
                'measures' => [
                    'amount' => ['label' => 'Amount', 'select' => 'SUM(pm.amount)', 'type' => 'money'],
                    'count' => ['label' => 'Payments', 'select' => 'COUNT(*)', 'type' => 'number'],
                ],
            ],
            'expenses' => [
                'label' => 'Expenses',
                'description' => 'Recorded expenses by category and report group.',
                'base' => fn (ReportPeriod $period): Builder => DB::table('expenses as e')
                    ->join('expense_categories as ec', 'ec.id', '=', 'e.expense_category_id')
                    ->whereBetween('e.expense_date', [$period->from->toDateString(), $period->to->toDateString()]),
                'dimensions' => [
                    'day' => ['label' => 'Day', 'select' => SqlDate::day('e.expense_date'), 'time' => true],
                    'month' => ['label' => 'Month', 'select' => SqlDate::month('e.expense_date'), 'time' => true],
                    'report_group' => ['label' => 'Report group', 'select' => 'ec.report_group'],
                    'category' => ['label' => 'Category', 'select' => 'ec.name'],
                    'payee' => ['label' => 'Paid to', 'select' => "COALESCE(e.payee, '—')"],
                    'method' => ['label' => 'Method', 'select' => 'e.method', 'labels' => fn (string $value): string => PaymentMethod::tryFrom($value)?->label() ?? $value],
                ],
                'measures' => [
                    'amount' => ['label' => 'Amount', 'select' => 'SUM(e.amount)', 'type' => 'money'],
                    'count' => ['label' => 'Expenses', 'select' => 'COUNT(*)', 'type' => 'number'],
                ],
            ],
            'stock_movements' => [
                'label' => 'Stock movements',
                'description' => 'Every stock in and out from the ledger, in base units.',
                'base' => fn (ReportPeriod $period): Builder => DB::table('stock_movements as sm')
                    ->join('products as p', 'p.id', '=', 'sm.product_id')
                    ->join('warehouses as w', 'w.id', '=', 'sm.warehouse_id')
                    ->whereBetween('sm.created_at', [$period->from, $period->to]),
                'dimensions' => [
                    'day' => ['label' => 'Day', 'select' => SqlDate::day('sm.created_at'), 'time' => true],
                    'month' => ['label' => 'Month', 'select' => SqlDate::month('sm.created_at'), 'time' => true],
                    'type' => ['label' => 'Movement', 'select' => 'sm.type', 'labels' => fn (string $value): string => StockMovementType::tryFrom($value)?->label() ?? $value],
                    'product' => ['label' => 'Product', 'select' => 'p.name'],
                    'warehouse' => ['label' => 'Warehouse', 'select' => 'w.name'],
                ],
                'measures' => [
                    'quantity_in' => ['label' => 'In', 'select' => 'SUM(CASE WHEN sm.quantity > 0 THEN sm.quantity ELSE 0 END)', 'type' => 'number'],
                    'quantity_out' => ['label' => 'Out', 'select' => 'SUM(CASE WHEN sm.quantity < 0 THEN -sm.quantity ELSE 0 END)', 'type' => 'number'],
                    'net_quantity' => ['label' => 'Net', 'select' => 'SUM(sm.quantity)', 'type' => 'number'],
                    'count' => ['label' => 'Movements', 'select' => 'COUNT(*)', 'type' => 'number'],
                ],
            ],
            'purchases' => [
                'label' => 'Purchases received',
                'description' => 'Goods received from suppliers, valued at the received cost (shipping excluded).',
                'base' => fn (ReportPeriod $period): Builder => DB::table('goods_receipt_items as gi')
                    ->join('goods_receipts as gr', 'gr.id', '=', 'gi.goods_receipt_id')
                    ->join('purchase_order_items as poi', 'poi.id', '=', 'gi.purchase_order_item_id')
                    ->join('purchase_orders as po', 'po.id', '=', 'gr.purchase_order_id')
                    ->join('suppliers as sp', 'sp.id', '=', 'po.supplier_id')
                    ->join('products as p', 'p.id', '=', 'poi.product_id')
                    ->whereBetween('gr.received_date', [$period->from->toDateString(), $period->to->toDateString()]),
                'dimensions' => [
                    'day' => ['label' => 'Day', 'select' => SqlDate::day('gr.received_date'), 'time' => true],
                    'month' => ['label' => 'Month', 'select' => SqlDate::month('gr.received_date'), 'time' => true],
                    'supplier' => ['label' => 'Supplier', 'select' => 'sp.name'],
                    'product' => ['label' => 'Product', 'select' => 'p.name'],
                ],
                'measures' => [
                    'received_value' => ['label' => 'Value received', 'select' => 'SUM(gi.amount)', 'type' => 'money'],
                    'quantity' => ['label' => 'Qty (base units)', 'select' => 'SUM(gi.quantity * poi.conversion_factor)', 'type' => 'number'],
                    'receipts' => ['label' => 'Receipts', 'select' => 'COUNT(DISTINCT gr.id)', 'type' => 'number'],
                ],
            ],
        ];
    }
}
