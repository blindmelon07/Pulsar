import { Link } from '@inertiajs/react';
import { ClipboardList, Plus, Search } from 'lucide-react';
import { EmptyState } from '@/components/empty-state';
import { PageHeader } from '@/components/page-header';
import type { BadgeTone } from '@/components/ui/badge';
import { Badge } from '@/components/ui/badge';
import { buttonClasses } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Input, Select } from '@/components/ui/input';
import { Pagination } from '@/components/ui/pagination';
import { Table, TBody, TD, TH, THead, TR } from '@/components/ui/table';
import { useCan } from '@/hooks/use-can';
import { useFilters } from '@/hooks/use-filters';
import { formatMoney } from '@/lib/format';
import { create, index, show } from '@/routes/purchase-orders';
import type { IdName, Option, Paginated } from '@/types';

type OrderRow = {
    id: number;
    number: string;
    supplier: string;
    warehouse: string;
    order_date: string;
    total: string;
    received_total: string;
    balance: string;
    due_date: string | null;
    status: string;
    status_label: string;
};

const statusTones: Record<string, BadgeTone> = {
    draft: 'gray',
    ordered: 'blue',
    partially_received: 'amber',
    received: 'green',
    cancelled: 'red',
};

export default function PurchaseOrdersIndex({
    orders,
    filters: initialFilters,
    statuses,
    suppliers,
}: {
    orders: Paginated<OrderRow>;
    filters: { search: string; status: string | null; supplier: number | null };
    statuses: Option[];
    suppliers: IdName[];
}) {
    const canManage = useCan()('purchases.manage');
    const { filters, update } = useFilters(index.url(), initialFilters);

    return (
        <>
            <PageHeader
                title="Purchase orders"
                description="Orders to suppliers. What you owe grows as goods are received."
                actions={
                    canManage && (
                        <Link href={create.url()} className={buttonClasses()}>
                            <Plus />
                            New purchase order
                        </Link>
                    )
                }
            />
            <Card>
                <div className="grid gap-3 border-b border-slate-100 p-4 md:grid-cols-3">
                    <div className="relative">
                        <Search className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-slate-400" />
                        <Input
                            type="search"
                            placeholder="PO number or supplier invoice (SI)"
                            className="pl-9"
                            value={filters.search}
                            onChange={(e) =>
                                update('search', e.target.value, true)
                            }
                        />
                    </div>
                    <Select
                        value={filters.supplier ?? ''}
                        onChange={(e) =>
                            update(
                                'supplier',
                                e.target.value ? Number(e.target.value) : null,
                            )
                        }
                    >
                        <option value="">All suppliers</option>
                        {suppliers.map((supplier) => (
                            <option key={supplier.id} value={supplier.id}>
                                {supplier.name}
                            </option>
                        ))}
                    </Select>
                    <Select
                        value={filters.status ?? ''}
                        onChange={(e) =>
                            update('status', e.target.value || null)
                        }
                    >
                        <option value="">All statuses</option>
                        {statuses.map((status) => (
                            <option key={status.value} value={status.value}>
                                {status.label}
                            </option>
                        ))}
                    </Select>
                </div>
                {orders.data.length === 0 ? (
                    <EmptyState
                        icon={ClipboardList}
                        title="No purchase orders found"
                    />
                ) : (
                    <Table>
                        <THead>
                            <tr>
                                <TH>PO</TH>
                                <TH>Supplier</TH>
                                <TH>Deliver to</TH>
                                <TH className="text-right">Ordered</TH>
                                <TH className="text-right">Received</TH>
                                <TH className="text-right">Balance</TH>
                                <TH>Status</TH>
                            </tr>
                        </THead>
                        <TBody>
                            {orders.data.map((order) => (
                                <TR key={order.id}>
                                    <TD>
                                        <Link
                                            href={show.url(order.id)}
                                            className="font-medium text-slate-900 hover:text-primary"
                                        >
                                            {order.number}
                                        </Link>
                                        <p className="text-xs text-slate-500">
                                            {order.order_date}
                                        </p>
                                    </TD>
                                    <TD>{order.supplier}</TD>
                                    <TD>{order.warehouse}</TD>
                                    <TD className="text-right tabular-nums">
                                        {formatMoney(order.total)}
                                    </TD>
                                    <TD className="text-right tabular-nums">
                                        {formatMoney(order.received_total)}
                                    </TD>
                                    <TD className="text-right tabular-nums">
                                        {Number(order.balance) === 0
                                            ? '—'
                                            : formatMoney(order.balance)}
                                        {order.due_date &&
                                            Number(order.balance) > 0 && (
                                                <p className="text-xs text-slate-500">
                                                    due {order.due_date}
                                                </p>
                                            )}
                                    </TD>
                                    <TD>
                                        <Badge tone={statusTones[order.status]}>
                                            {order.status_label}
                                        </Badge>
                                    </TD>
                                </TR>
                            ))}
                        </TBody>
                    </Table>
                )}
                <Pagination paginator={orders} />
            </Card>
        </>
    );
}
