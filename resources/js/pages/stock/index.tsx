import { Link } from '@inertiajs/react';
import { Boxes, ClipboardList, Search } from 'lucide-react';
import { EmptyState } from '@/components/empty-state';
import { PageHeader } from '@/components/page-header';
import { Badge } from '@/components/ui/badge';
import { buttonClasses } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Checkbox, Input, Select } from '@/components/ui/input';
import { Pagination } from '@/components/ui/pagination';
import { Table, TBody, TD, TH, THead, TR } from '@/components/ui/table';
import { useCan } from '@/hooks/use-can';
import { useFilters } from '@/hooks/use-filters';
import { formatMoney, formatQuantity } from '@/lib/format';
import { index } from '@/routes/stock';
import { create as adjust } from '@/routes/stock-adjustments';
import type { IdName, Paginated } from '@/types';

type StockRow = {
    id: number;
    product_id: number;
    sku: string;
    name: string;
    unit: string;
    warehouse: string;
    warehouse_id: number;
    bin_location: string | null;
    quantity: number;
    reorder_level: number;
    value: number;
};

type Filters = { search: string; warehouse: number | null; low: boolean };

export default function StockIndex({
    stocks,
    warehouses,
    filters: initialFilters,
}: {
    stocks: Paginated<StockRow>;
    warehouses: IdName[];
    filters: Filters;
}) {
    const canAdjust = useCan()('stock.adjust');
    const { filters, update } = useFilters(index.url(), initialFilters);

    return (
        <>
            <PageHeader
                title="Stock levels"
                description="On-hand quantity per product in each warehouse."
                actions={
                    canAdjust && (
                        <Link
                            href={adjust.url({
                                query: filters.warehouse
                                    ? { warehouse: filters.warehouse }
                                    : {},
                            })}
                            className={buttonClasses()}
                        >
                            <ClipboardList />
                            Adjust stock
                        </Link>
                    )
                }
            />

            <Card>
                <div className="flex flex-col gap-3 border-b border-slate-100 p-4 md:flex-row md:items-center">
                    <div className="relative flex-1">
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
                        className="md:w-56"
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
                    <Checkbox
                        id="low"
                        label="Low stock only"
                        checked={filters.low}
                        onChange={(e) => update('low', e.target.checked)}
                    />
                </div>

                {stocks.data.length === 0 ? (
                    <EmptyState
                        icon={Boxes}
                        title="No stock records"
                        description="Stock appears here once it is received or adjusted into a warehouse."
                    />
                ) : (
                    <Table>
                        <THead>
                            <tr>
                                <TH>Product</TH>
                                <TH>Warehouse</TH>
                                <TH className="text-right">On hand</TH>
                                <TH className="text-right">Reorder at</TH>
                                <TH className="text-right">Value (cost)</TH>
                            </tr>
                        </THead>
                        <TBody>
                            {stocks.data.map((stock) => {
                                const isLow =
                                    stock.reorder_level > 0 &&
                                    stock.quantity <= stock.reorder_level;

                                return (
                                    <TR key={stock.id}>
                                        <TD>
                                            <span className="font-medium text-slate-900">
                                                {stock.name}
                                            </span>
                                            <p className="text-xs text-slate-500">
                                                {stock.sku}
                                            </p>
                                        </TD>
                                        <TD>
                                            {stock.warehouse}
                                            {stock.bin_location && (
                                                <p className="text-xs text-slate-500">
                                                    Bin {stock.bin_location}
                                                </p>
                                            )}
                                        </TD>
                                        <TD className="text-right tabular-nums">
                                            {isLow ? (
                                                <Badge
                                                    tone={
                                                        stock.quantity <= 0
                                                            ? 'red'
                                                            : 'amber'
                                                    }
                                                >
                                                    {formatQuantity(
                                                        stock.quantity,
                                                    )}{' '}
                                                    {stock.unit}
                                                </Badge>
                                            ) : (
                                                <span className="font-medium">
                                                    {formatQuantity(
                                                        stock.quantity,
                                                    )}{' '}
                                                    {stock.unit}
                                                </span>
                                            )}
                                        </TD>
                                        <TD className="text-right text-slate-500 tabular-nums">
                                            {formatQuantity(
                                                stock.reorder_level,
                                            )}
                                        </TD>
                                        <TD className="text-right tabular-nums">
                                            {formatMoney(stock.value)}
                                        </TD>
                                    </TR>
                                );
                            })}
                        </TBody>
                    </Table>
                )}
                <Pagination paginator={stocks} />
            </Card>
        </>
    );
}
