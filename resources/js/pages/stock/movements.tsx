import { ArrowLeftRight, Search } from 'lucide-react';
import { EmptyState } from '@/components/empty-state';
import { PageHeader } from '@/components/page-header';
import { Card } from '@/components/ui/card';
import { Input, Select } from '@/components/ui/input';
import { Pagination } from '@/components/ui/pagination';
import { Table, TBody, TD, TH, THead, TR } from '@/components/ui/table';
import { useFilters } from '@/hooks/use-filters';
import { formatDateTime, formatQuantity } from '@/lib/format';
import { index } from '@/routes/stock-movements';
import type { IdName, Option, Paginated } from '@/types';

type MovementRow = {
    id: number;
    created_at: string | null;
    type: string;
    type_label: string;
    sku: string;
    product: string;
    warehouse: string;
    quantity: number;
    balance_after: number;
    notes: string | null;
    user: string | null;
};

type Filters = {
    search: string;
    warehouse: number | null;
    type: string | null;
    from: string | null;
    to: string | null;
};

export default function StockMovements({
    movements,
    warehouses,
    types,
    filters: initialFilters,
}: {
    movements: Paginated<MovementRow>;
    warehouses: IdName[];
    types: Option[];
    filters: Filters;
}) {
    const { filters, update } = useFilters(index.url(), initialFilters);

    return (
        <>
            <PageHeader
                title="Stock movements"
                description="The ledger of every stock in and out, with the running balance."
            />

            <Card>
                <div className="grid gap-3 border-b border-slate-100 p-4 md:grid-cols-2 xl:grid-cols-5">
                    <div className="relative xl:col-span-2">
                        <Search className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-slate-400" />
                        <Input
                            type="search"
                            placeholder="Search product name or SKU"
                            className="pl-9"
                            value={filters.search}
                            onChange={(e) =>
                                update('search', e.target.value, true)
                            }
                        />
                    </div>
                    <Select
                        value={filters.warehouse ?? ''}
                        onChange={(e) =>
                            update(
                                'warehouse',
                                e.target.value ? Number(e.target.value) : null,
                            )
                        }
                    >
                        <option value="">All warehouses</option>
                        {warehouses.map((warehouse) => (
                            <option key={warehouse.id} value={warehouse.id}>
                                {warehouse.name}
                            </option>
                        ))}
                    </Select>
                    <Select
                        value={filters.type ?? ''}
                        onChange={(e) => update('type', e.target.value || null)}
                    >
                        <option value="">All types</option>
                        {types.map((type) => (
                            <option key={type.value} value={type.value}>
                                {type.label}
                            </option>
                        ))}
                    </Select>
                    <div className="flex gap-2">
                        <Input
                            type="date"
                            aria-label="From date"
                            value={filters.from ?? ''}
                            onChange={(e) =>
                                update('from', e.target.value || null)
                            }
                        />
                        <Input
                            type="date"
                            aria-label="To date"
                            value={filters.to ?? ''}
                            onChange={(e) =>
                                update('to', e.target.value || null)
                            }
                        />
                    </div>
                </div>

                {movements.data.length === 0 ? (
                    <EmptyState
                        icon={ArrowLeftRight}
                        title="No movements found"
                    />
                ) : (
                    <Table>
                        <THead>
                            <tr>
                                <TH>Date</TH>
                                <TH>Product</TH>
                                <TH>Warehouse</TH>
                                <TH>Type</TH>
                                <TH className="text-right">Qty</TH>
                                <TH className="text-right">Balance</TH>
                                <TH>Notes</TH>
                            </tr>
                        </THead>
                        <TBody>
                            {movements.data.map((movement) => (
                                <TR key={movement.id}>
                                    <TD className="whitespace-nowrap text-slate-500">
                                        {formatDateTime(movement.created_at)}
                                    </TD>
                                    <TD>
                                        <span className="font-medium text-slate-900">
                                            {movement.product}
                                        </span>
                                        <p className="text-xs text-slate-500">
                                            {movement.sku}
                                        </p>
                                    </TD>
                                    <TD>{movement.warehouse}</TD>
                                    <TD className="whitespace-nowrap">
                                        {movement.type_label}
                                    </TD>
                                    <TD
                                        className={
                                            movement.quantity < 0
                                                ? 'text-right font-medium text-red-600 tabular-nums'
                                                : 'text-right font-medium text-emerald-600 tabular-nums'
                                        }
                                    >
                                        {movement.quantity > 0 ? '+' : ''}
                                        {formatQuantity(movement.quantity)}
                                    </TD>
                                    <TD className="text-right tabular-nums">
                                        {formatQuantity(movement.balance_after)}
                                    </TD>
                                    <TD className="max-w-56">
                                        <p className="truncate">
                                            {movement.notes ?? '—'}
                                        </p>
                                        {movement.user && (
                                            <p className="text-xs text-slate-500">
                                                by {movement.user}
                                            </p>
                                        )}
                                    </TD>
                                </TR>
                            ))}
                        </TBody>
                    </Table>
                )}
                <Pagination paginator={movements} />
            </Card>
        </>
    );
}
