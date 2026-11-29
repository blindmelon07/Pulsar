import { Link } from '@inertiajs/react';
import { Receipt, Search } from 'lucide-react';
import { EmptyState } from '@/components/empty-state';
import { PageHeader } from '@/components/page-header';
import type { BadgeTone } from '@/components/ui/badge';
import { Badge } from '@/components/ui/badge';
import { Card } from '@/components/ui/card';
import { Input, Select } from '@/components/ui/input';
import { Pagination } from '@/components/ui/pagination';
import { Table, TBody, TD, TH, THead, TR } from '@/components/ui/table';
import { useFilters } from '@/hooks/use-filters';
import { formatDateTime, formatMoney } from '@/lib/format';
import { index, show } from '@/routes/sales';
import type { Option, Paginated } from '@/types';

type SaleRow = {
    id: number;
    number: string;
    sold_at: string;
    customer: string | null;
    cashier: string;
    amount_due: string;
    balance: string;
    status: string;
    payment_status: string;
    payment_status_label: string;
};

type Filters = {
    search: string;
    status: string | null;
    payment_status: string | null;
    from: string | null;
    to: string | null;
};

const paymentTones: Record<string, BadgeTone> = {
    paid: 'green',
    partial: 'amber',
    unpaid: 'red',
};

export default function SalesIndex({
    sales,
    totals,
    filters: initialFilters,
    paymentStatuses,
}: {
    sales: Paginated<SaleRow>;
    totals: { count: number; sales: number; balance: number };
    filters: Filters;
    paymentStatuses: Option[];
}) {
    const { filters, update } = useFilters(index.url(), initialFilters);

    return (
        <>
            <PageHeader
                title="Sales"
                description="Every invoice rung up at the POS or converted from a quotation."
            />

            <div className="mb-4 grid gap-4 sm:grid-cols-3">
                <Card className="p-4">
                    <p className="text-sm text-slate-500">
                        Sales (net of returns)
                    </p>
                    <p className="text-xl font-semibold tabular-nums">
                        {formatMoney(totals.sales)}
                    </p>
                </Card>
                <Card className="p-4">
                    <p className="text-sm text-slate-500">Invoices</p>
                    <p className="text-xl font-semibold tabular-nums">
                        {totals.count.toLocaleString()}
                    </p>
                </Card>
                <Card className="p-4">
                    <p className="text-sm text-slate-500">Still owed</p>
                    <p className="text-xl font-semibold text-amber-700 tabular-nums">
                        {formatMoney(totals.balance)}
                    </p>
                </Card>
            </div>

            <Card>
                <div className="grid gap-3 border-b border-slate-100 p-4 md:grid-cols-2 xl:grid-cols-5">
                    <div className="relative xl:col-span-2">
                        <Search className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-slate-400" />
                        <Input
                            type="search"
                            placeholder="Invoice no., reference or customer"
                            className="pl-9"
                            value={filters.search}
                            onChange={(e) =>
                                update('search', e.target.value, true)
                            }
                        />
                    </div>
                    <Select
                        value={filters.payment_status ?? ''}
                        onChange={(e) =>
                            update('payment_status', e.target.value || null)
                        }
                    >
                        <option value="">Any payment status</option>
                        {paymentStatuses.map((status) => (
                            <option key={status.value} value={status.value}>
                                {status.label}
                            </option>
                        ))}
                    </Select>
                    <Select
                        value={filters.status ?? ''}
                        onChange={(e) =>
                            update('status', e.target.value || null)
                        }
                    >
                        <option value="">Completed and voided</option>
                        <option value="completed">Completed</option>
                        <option value="voided">Voided</option>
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

                {sales.data.length === 0 ? (
                    <EmptyState icon={Receipt} title="No sales found" />
                ) : (
                    <Table>
                        <THead>
                            <tr>
                                <TH>Invoice</TH>
                                <TH>Date</TH>
                                <TH>Customer</TH>
                                <TH>Cashier</TH>
                                <TH className="text-right">Amount</TH>
                                <TH className="text-right">Balance</TH>
                                <TH>Status</TH>
                            </tr>
                        </THead>
                        <TBody>
                            {sales.data.map((sale) => (
                                <TR key={sale.id}>
                                    <TD>
                                        <Link
                                            href={show.url(sale.id)}
                                            className="font-medium text-slate-900 hover:text-primary"
                                        >
                                            {sale.number}
                                        </Link>
                                    </TD>
                                    <TD className="whitespace-nowrap text-slate-500">
                                        {formatDateTime(sale.sold_at)}
                                    </TD>
                                    <TD>
                                        {sale.customer ?? (
                                            <span className="text-slate-400">
                                                Walk-in
                                            </span>
                                        )}
                                    </TD>
                                    <TD>{sale.cashier}</TD>
                                    <TD className="text-right font-medium tabular-nums">
                                        {formatMoney(sale.amount_due)}
                                    </TD>
                                    <TD className="text-right tabular-nums">
                                        {Number(sale.balance) > 0
                                            ? formatMoney(sale.balance)
                                            : '—'}
                                    </TD>
                                    <TD>
                                        {sale.status === 'voided' ? (
                                            <Badge tone="gray">Voided</Badge>
                                        ) : (
                                            <Badge
                                                tone={
                                                    paymentTones[
                                                        sale.payment_status
                                                    ]
                                                }
                                            >
                                                {sale.payment_status_label}
                                            </Badge>
                                        )}
                                    </TD>
                                </TR>
                            ))}
                        </TBody>
                    </Table>
                )}
                <Pagination paginator={sales} />
            </Card>
        </>
    );
}
