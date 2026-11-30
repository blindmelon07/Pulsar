import { Link } from '@inertiajs/react';
import { PackageCheck, Search } from 'lucide-react';
import { EmptyState } from '@/components/empty-state';
import { PageHeader } from '@/components/page-header';
import type { BadgeTone } from '@/components/ui/badge';
import { Badge } from '@/components/ui/badge';
import { Card } from '@/components/ui/card';
import { Input, Select } from '@/components/ui/input';
import { Pagination } from '@/components/ui/pagination';
import { Table, TBody, TD, TH, THead, TR } from '@/components/ui/table';
import { useFilters } from '@/hooks/use-filters';
import { formatDateTime } from '@/lib/format';
import { index, show } from '@/routes/deliveries';
import { show as showSale } from '@/routes/sales';
import { show as showTrip } from '@/routes/trips';
import type { Option, Paginated } from '@/types';

type DeliveryRow = {
    id: number;
    number: string;
    customer: string;
    sale_id: number;
    sale: string;
    trip_id: number | null;
    trip: string | null;
    status: string;
    status_label: string;
    delivered_at: string | null;
    created_at: string | null;
};

const tones: Record<string, BadgeTone> = {
    pending: 'gray',
    picked: 'blue',
    loaded: 'violet',
    in_transit: 'amber',
    delivered: 'green',
    partially_delivered: 'amber',
    failed: 'red',
    returned: 'red',
};

export default function DeliveriesIndex({
    deliveries,
    filters: initialFilters,
    statuses,
}: {
    deliveries: Paginated<DeliveryRow>;
    filters: { search: string; status: string | null };
    statuses: Option[];
}) {
    const { filters, update } = useFilters(index.url(), initialFilters);

    return (
        <>
            <PageHeader
                title="Deliveries"
                description="Delivery receipts (DR) created from sales. Open a sale to create one."
            />
            <Card>
                <div className="flex flex-col gap-3 border-b border-slate-100 p-4 sm:flex-row">
                    <div className="relative flex-1">
                        <Search className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-slate-400" />
                        <Input
                            type="search"
                            placeholder="DR, invoice or customer"
                            className="pl-9"
                            value={filters.search}
                            onChange={(e) =>
                                update('search', e.target.value, true)
                            }
                        />
                    </div>
                    <Select
                        className="sm:w-56"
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
                {deliveries.data.length === 0 ? (
                    <EmptyState
                        icon={PackageCheck}
                        title="No deliveries found"
                    />
                ) : (
                    <Table>
                        <THead>
                            <tr>
                                <TH>DR</TH>
                                <TH>Customer</TH>
                                <TH>Invoice</TH>
                                <TH>Trip</TH>
                                <TH>Status</TH>
                            </tr>
                        </THead>
                        <TBody>
                            {deliveries.data.map((delivery) => (
                                <TR key={delivery.id}>
                                    <TD>
                                        <Link
                                            href={show.url(delivery.id)}
                                            className="font-medium text-slate-900 hover:text-primary"
                                        >
                                            {delivery.number}
                                        </Link>
                                        <p className="text-xs text-slate-500">
                                            {formatDateTime(
                                                delivery.created_at,
                                            )}
                                        </p>
                                    </TD>
                                    <TD>{delivery.customer}</TD>
                                    <TD>
                                        <Link
                                            href={showSale.url(
                                                delivery.sale_id,
                                            )}
                                            className="hover:text-primary"
                                        >
                                            {delivery.sale}
                                        </Link>
                                    </TD>
                                    <TD>
                                        {delivery.trip_id ? (
                                            <Link
                                                href={showTrip.url(
                                                    delivery.trip_id,
                                                )}
                                                className="hover:text-primary"
                                            >
                                                {delivery.trip}
                                            </Link>
                                        ) : (
                                            <span className="text-slate-400">
                                                Not on a trip
                                            </span>
                                        )}
                                    </TD>
                                    <TD>
                                        <Badge tone={tones[delivery.status]}>
                                            {delivery.status_label}
                                        </Badge>
                                        {delivery.delivered_at && (
                                            <p className="text-xs text-slate-500">
                                                {formatDateTime(
                                                    delivery.delivered_at,
                                                )}
                                            </p>
                                        )}
                                    </TD>
                                </TR>
                            ))}
                        </TBody>
                    </Table>
                )}
                <Pagination paginator={deliveries} />
            </Card>
        </>
    );
}
