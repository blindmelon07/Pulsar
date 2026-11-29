import { Link } from '@inertiajs/react';
import { FileText, Plus, Search } from 'lucide-react';
import { EmptyState } from '@/components/empty-state';
import { PageHeader } from '@/components/page-header';
import type { BadgeTone } from '@/components/ui/badge';
import { Badge } from '@/components/ui/badge';
import { buttonClasses } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Input, Select } from '@/components/ui/input';
import { Pagination } from '@/components/ui/pagination';
import { Table, TBody, TD, TH, THead, TR } from '@/components/ui/table';
import { useFilters } from '@/hooks/use-filters';
import { formatDateTime, formatMoney } from '@/lib/format';
import { create, index, show } from '@/routes/quotations';
import type { Option, Paginated } from '@/types';

type QuotationRow = {
    id: number;
    number: string;
    customer: string;
    prepared_by: string;
    total: string;
    down_payment: number;
    status: string;
    status_label: string;
    valid_until: string | null;
    created_at: string | null;
};

const quotationTones: Record<string, BadgeTone> = {
    draft: 'amber',
    approved: 'blue',
    rejected: 'red',
    converted: 'green',
};

export default function QuotationsIndex({
    quotations,
    filters: initialFilters,
    statuses,
}: {
    quotations: Paginated<QuotationRow>;
    filters: { search: string; status: string | null };
    statuses: Option[];
}) {
    const { filters, update } = useFilters(index.url(), initialFilters);

    return (
        <>
            <PageHeader
                title="Quotations"
                description="Price offers that become sales once approved."
                actions={
                    <Link href={create.url()} className={buttonClasses()}>
                        <Plus />
                        New quotation
                    </Link>
                }
            />
            <Card>
                <div className="flex flex-col gap-3 border-b border-slate-100 p-4 sm:flex-row">
                    <div className="relative flex-1">
                        <Search className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-slate-400" />
                        <Input
                            type="search"
                            placeholder="Quotation no. or customer"
                            className="pl-9"
                            value={filters.search}
                            onChange={(e) =>
                                update('search', e.target.value, true)
                            }
                        />
                    </div>
                    <Select
                        className="sm:w-52"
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
                {quotations.data.length === 0 ? (
                    <EmptyState icon={FileText} title="No quotations found" />
                ) : (
                    <Table>
                        <THead>
                            <tr>
                                <TH>Quotation</TH>
                                <TH>Customer</TH>
                                <TH>Valid until</TH>
                                <TH className="text-right">Total</TH>
                                <TH className="text-right">Down payment</TH>
                                <TH>Status</TH>
                            </tr>
                        </THead>
                        <TBody>
                            {quotations.data.map((quotation) => (
                                <TR key={quotation.id}>
                                    <TD>
                                        <Link
                                            href={show.url(quotation.id)}
                                            className="font-medium text-slate-900 hover:text-primary"
                                        >
                                            {quotation.number}
                                        </Link>
                                        <p className="text-xs text-slate-500">
                                            {quotation.prepared_by} ·{' '}
                                            {formatDateTime(
                                                quotation.created_at,
                                            )}
                                        </p>
                                    </TD>
                                    <TD>{quotation.customer}</TD>
                                    <TD>{quotation.valid_until ?? '—'}</TD>
                                    <TD className="text-right font-medium tabular-nums">
                                        {formatMoney(quotation.total)}
                                    </TD>
                                    <TD className="text-right tabular-nums">
                                        {quotation.down_payment > 0
                                            ? formatMoney(
                                                  quotation.down_payment,
                                              )
                                            : '—'}
                                    </TD>
                                    <TD>
                                        <Badge
                                            tone={
                                                quotationTones[quotation.status]
                                            }
                                        >
                                            {quotation.status_label}
                                        </Badge>
                                    </TD>
                                </TR>
                            ))}
                        </TBody>
                    </Table>
                )}
                <Pagination paginator={quotations} />
            </Card>
        </>
    );
}
