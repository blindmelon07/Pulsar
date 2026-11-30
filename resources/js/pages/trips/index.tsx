import { Link, router, useForm } from '@inertiajs/react';
import { Plus, Route as RouteIcon } from 'lucide-react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import type {
    TripFormData,
    TripOptions,
} from '@/components/distribution/trip-fields';
import { TripFields } from '@/components/distribution/trip-fields';
import { EmptyState } from '@/components/empty-state';
import { PageHeader } from '@/components/page-header';
import type { BadgeTone } from '@/components/ui/badge';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Dialog } from '@/components/ui/dialog';
import { Input, Select } from '@/components/ui/input';
import { Pagination } from '@/components/ui/pagination';
import { Table, TBody, TD, TH, THead, TR } from '@/components/ui/table';
import { index, show, store } from '@/routes/trips';
import type { Option, Paginated } from '@/types';

type TripRow = {
    id: number;
    number: string;
    trip_date: string;
    route: string | null;
    vehicle: string | null;
    driver: string | null;
    stops_count: number;
    deliveries_count: number;
    status: string;
    status_label: string;
};

const tripTones: Record<string, BadgeTone> = {
    planned: 'gray',
    picked: 'blue',
    loaded: 'violet',
    in_progress: 'amber',
    completed: 'green',
    cancelled: 'red',
};

export default function TripsIndex({
    trips,
    filters,
    statuses,
    ...options
}: TripOptions & {
    trips: Paginated<TripRow>;
    filters: { status: string | null; date: string | null };
    statuses: Option[];
}) {
    const [open, setOpen] = useState(false);
    const form = useForm<TripFormData>({
        route_id: '',
        trip_date: new Date().toISOString().slice(0, 10),
        vehicle_id: '',
        warehouse_id: options.warehouses[0]?.id ?? '',
        driver_id: '',
        helper_id: '',
        sales_agent_id: '',
        notes: '',
    });

    function submit(event: FormEvent) {
        event.preventDefault();
        form.post(store.url());
    }

    function filter(key: 'status' | 'date', value: string) {
        router.get(
            index.url(),
            { ...filters, [key]: value || undefined },
            { preserveState: true, replace: true },
        );
    }

    return (
        <>
            <PageHeader
                title="Trips"
                description="Delivery runs: stops, crew and deliveries for a day."
                actions={
                    <Button onClick={() => setOpen(true)}>
                        <Plus />
                        Plan a trip
                    </Button>
                }
            />
            <Card>
                <div className="flex flex-col gap-3 border-b border-slate-100 p-4 sm:flex-row">
                    <Input
                        type="date"
                        className="sm:w-48"
                        value={filters.date ?? ''}
                        onChange={(e) => filter('date', e.target.value)}
                        aria-label="Date"
                    />
                    <Select
                        className="sm:w-48"
                        value={filters.status ?? ''}
                        onChange={(e) => filter('status', e.target.value)}
                    >
                        <option value="">All statuses</option>
                        {statuses.map((status) => (
                            <option key={status.value} value={status.value}>
                                {status.label}
                            </option>
                        ))}
                    </Select>
                </div>
                {trips.data.length === 0 ? (
                    <EmptyState icon={RouteIcon} title="No trips found" />
                ) : (
                    <Table>
                        <THead>
                            <tr>
                                <TH>Trip</TH>
                                <TH>Route</TH>
                                <TH>Vehicle / driver</TH>
                                <TH className="text-right">Stops</TH>
                                <TH className="text-right">Deliveries</TH>
                                <TH>Status</TH>
                            </tr>
                        </THead>
                        <TBody>
                            {trips.data.map((trip) => (
                                <TR key={trip.id}>
                                    <TD>
                                        <Link
                                            href={show.url(trip.id)}
                                            className="font-medium text-slate-900 hover:text-primary"
                                        >
                                            {trip.number}
                                        </Link>
                                        <p className="text-xs text-slate-500">
                                            {trip.trip_date}
                                        </p>
                                    </TD>
                                    <TD>{trip.route ?? '—'}</TD>
                                    <TD>
                                        {trip.vehicle ?? '—'}
                                        {trip.driver && (
                                            <p className="text-xs text-slate-500">
                                                {trip.driver}
                                            </p>
                                        )}
                                    </TD>
                                    <TD className="text-right tabular-nums">
                                        {trip.stops_count}
                                    </TD>
                                    <TD className="text-right tabular-nums">
                                        {trip.deliveries_count}
                                    </TD>
                                    <TD>
                                        <Badge tone={tripTones[trip.status]}>
                                            {trip.status_label}
                                        </Badge>
                                    </TD>
                                </TR>
                            ))}
                        </TBody>
                    </Table>
                )}
                <Pagination paginator={trips} />
            </Card>
            <Dialog
                open={open}
                onClose={() => setOpen(false)}
                title="Plan a trip"
                className="max-w-2xl"
            >
                <form onSubmit={submit} className="flex flex-col gap-4">
                    <TripFields
                        data={form.data}
                        setData={form.setData}
                        errors={form.errors}
                        options={options}
                    />
                    <div className="flex justify-end gap-2">
                        <Button
                            variant="outline"
                            onClick={() => setOpen(false)}
                        >
                            Cancel
                        </Button>
                        <Button type="submit" disabled={form.processing}>
                            Create trip
                        </Button>
                    </div>
                </form>
            </Dialog>
        </>
    );
}
