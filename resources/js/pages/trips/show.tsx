import { Link, router, useForm } from '@inertiajs/react';
import {
    ArrowDown,
    ArrowUp,
    ChevronRight,
    FileText,
    Plus,
    Printer,
    X,
} from 'lucide-react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import { StopMap } from '@/components/distribution/stop-map';
import type {
    TripFormData,
    TripOptions,
} from '@/components/distribution/trip-fields';
import { TripFields } from '@/components/distribution/trip-fields';
import { PageHeader } from '@/components/page-header';
import type { BadgeTone } from '@/components/ui/badge';
import { Badge } from '@/components/ui/badge';
import { Button, buttonClasses } from '@/components/ui/button';
import { Card, CardBody, CardHeader } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/input';
import { Table, TBody, TD, TH, THead, TR } from '@/components/ui/table';
import { formatDateTime, formatMoney } from '@/lib/format';
import { show as showDelivery } from '@/routes/deliveries';
import { show as showSale } from '@/routes/sales';
import {
    advance,
    cancel,
    collectionList,
    index,
    loadingSheet,
    pickList,
    update,
} from '@/routes/trips';
import {
    destroy as removeDelivery,
    store as addDeliveries,
} from '@/routes/trips/deliveries';
import { reorder } from '@/routes/trips/stops';

type Trip = {
    id: number;
    number: string;
    route_id: number | null;
    vehicle_id: number | null;
    warehouse_id: number;
    driver_id: number | null;
    helper_id: number | null;
    sales_agent_id: number | null;
    notes: string | null;
    trip_date: string;
    status: string;
    status_label: string;
    next_status_label: string | null;
    is_editable: boolean;
    route: string | null;
    vehicle: string | null;
    warehouse: string;
    driver: string | null;
    helper: string | null;
    sales_agent: string | null;
};

type Stop = {
    id: number;
    sequence: number;
    customer: string;
    code: string;
    address: string | null;
    phone: string | null;
    latitude: number | null;
    longitude: number | null;
    status: string;
    status_label: string;
    checked_in_at: string | null;
    notes: string | null;
};

type DeliveryRow = {
    id: number;
    number: string;
    customer: string;
    sale_id: number;
    sale: string;
    amount: string;
    balance: string;
    items_count: number;
    status: string;
    status_label: string;
};

type PendingDelivery = {
    id: number;
    number: string;
    customer: string;
    sale: string;
    amount: string;
};

const tripTones: Record<string, BadgeTone> = {
    planned: 'gray',
    picked: 'blue',
    loaded: 'violet',
    in_progress: 'amber',
    completed: 'green',
    cancelled: 'red',
};
const deliveryTones: Record<string, BadgeTone> = {
    pending: 'gray',
    picked: 'blue',
    loaded: 'violet',
    in_transit: 'amber',
    delivered: 'green',
    partially_delivered: 'amber',
    failed: 'red',
    returned: 'red',
};
const stopTones: Record<string, BadgeTone> = {
    pending: 'gray',
    visited: 'green',
    skipped: 'red',
};

const nextStepHelp: Record<string, string> = {
    planned: 'Mark picked once the items on the pick list have been pulled.',
    picked: 'Mark loaded once everything is on the vehicle.',
    loaded: 'Start the trip when the vehicle leaves. Drivers then complete deliveries in the field app.',
    in_progress:
        'Complete the trip when the vehicle is back. Anything not delivered returns to stock.',
};

export default function TripShow({
    trip,
    stops,
    deliveries,
    pendingDeliveries,
    ...options
}: TripOptions & {
    trip: Trip;
    stops: Stop[];
    deliveries: DeliveryRow[];
    pendingDeliveries: PendingDelivery[];
}) {
    const [selected, setSelected] = useState<number[]>([]);
    const [editing, setEditing] = useState(false);
    const form = useForm<TripFormData>({
        route_id: trip.route_id ?? '',
        trip_date: trip.trip_date,
        vehicle_id: trip.vehicle_id ?? '',
        warehouse_id: trip.warehouse_id,
        driver_id: trip.driver_id ?? '',
        helper_id: trip.helper_id ?? '',
        sales_agent_id: trip.sales_agent_id ?? '',
        notes: trip.notes ?? '',
    });

    function saveDetails(event: FormEvent) {
        event.preventDefault();
        form.put(update.url(trip.id), {
            preserveScroll: true,
            onSuccess: () => setEditing(false),
        });
    }

    function moveStop(position: number, direction: -1 | 1) {
        const ids = stops.map((stop) => stop.id);
        const target = position + direction;

        if (target < 0 || target >= ids.length) {
            return;
        }

        [ids[position], ids[target]] = [ids[target], ids[position]];
        router.put(
            reorder.url(trip.id),
            { stop_ids: ids },
            { preserveScroll: true },
        );
    }

    function advanceTrip() {
        if (
            trip.status === 'in_progress' &&
            !window.confirm(
                'Complete the trip? Undelivered goods will be returned to stock.',
            )
        ) {
            return;
        }

        router.post(advance.url(trip.id), {}, { preserveScroll: true });
    }

    return (
        <>
            <PageHeader
                title={`Trip ${trip.number}`}
                description={`${trip.trip_date} · loads from ${trip.warehouse}${trip.route ? ` · ${trip.route}` : ''}`}
                backHref={index.url()}
                actions={
                    <>
                        <Badge tone={tripTones[trip.status]}>
                            {trip.status_label}
                        </Badge>
                        <a
                            href={pickList.url(trip.id)}
                            target="_blank"
                            rel="noreferrer"
                            className={buttonClasses('outline', 'sm')}
                        >
                            <Printer />
                            Pick list
                        </a>
                        <a
                            href={loadingSheet.url(trip.id)}
                            target="_blank"
                            rel="noreferrer"
                            className={buttonClasses('outline', 'sm')}
                        >
                            <FileText />
                            Loading sheet
                        </a>
                        <a
                            href={collectionList.url(trip.id)}
                            target="_blank"
                            rel="noreferrer"
                            className={buttonClasses('outline', 'sm')}
                        >
                            <FileText />
                            Collection list
                        </a>
                        {trip.is_editable && (
                            <Button
                                variant="outline"
                                size="sm"
                                onClick={() =>
                                    window.confirm(
                                        'Cancel this trip? Its deliveries go back to pending.',
                                    ) &&
                                    router.post(
                                        cancel.url(trip.id),
                                        {},
                                        { preserveScroll: true },
                                    )
                                }
                            >
                                <X />
                                Cancel
                            </Button>
                        )}
                        {trip.next_status_label && (
                            <Button size="sm" onClick={advanceTrip}>
                                <ChevronRight />
                                Mark {trip.next_status_label.toLowerCase()}
                            </Button>
                        )}
                    </>
                }
            />
            {nextStepHelp[trip.status] && (
                <p className="-mt-3 mb-6 text-sm text-slate-500">
                    {nextStepHelp[trip.status]}
                </p>
            )}

            <div className="grid gap-6 lg:grid-cols-3">
                <div className="flex flex-col gap-6 lg:col-span-2">
                    <Card>
                        <CardHeader
                            title="Deliveries"
                            description="Each delivery follows the trip's status."
                        />
                        {deliveries.length === 0 ? (
                            <p className="p-5 text-sm text-slate-500">
                                No deliveries on this trip yet.
                            </p>
                        ) : (
                            <Table>
                                <THead>
                                    <tr>
                                        <TH>DR</TH>
                                        <TH>Customer</TH>
                                        <TH>Invoice</TH>
                                        <TH className="text-right">Balance</TH>
                                        <TH>Status</TH>
                                        <TH className="w-10" />
                                    </tr>
                                </THead>
                                <TBody>
                                    {deliveries.map((delivery) => (
                                        <TR key={delivery.id}>
                                            <TD>
                                                <Link
                                                    href={showDelivery.url(
                                                        delivery.id,
                                                    )}
                                                    className="font-medium text-slate-900 hover:text-primary"
                                                >
                                                    {delivery.number}
                                                </Link>
                                                <p className="text-xs text-slate-500">
                                                    {delivery.items_count}{' '}
                                                    item(s)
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
                                            <TD className="text-right tabular-nums">
                                                {Number(delivery.balance) > 0
                                                    ? formatMoney(
                                                          delivery.balance,
                                                      )
                                                    : '—'}
                                            </TD>
                                            <TD>
                                                <Badge
                                                    tone={
                                                        deliveryTones[
                                                            delivery.status
                                                        ]
                                                    }
                                                >
                                                    {delivery.status_label}
                                                </Badge>
                                            </TD>
                                            <TD>
                                                {trip.is_editable && (
                                                    <Button
                                                        variant="ghost"
                                                        size="icon"
                                                        aria-label="Take off trip"
                                                        className="text-slate-400 hover:text-red-600"
                                                        onClick={() =>
                                                            router.delete(
                                                                removeDelivery.url(
                                                                    {
                                                                        trip: trip.id,
                                                                        delivery:
                                                                            delivery.id,
                                                                    },
                                                                ),
                                                                {
                                                                    preserveScroll: true,
                                                                },
                                                            )
                                                        }
                                                    >
                                                        <X />
                                                    </Button>
                                                )}
                                            </TD>
                                        </TR>
                                    ))}
                                </TBody>
                            </Table>
                        )}
                    </Card>

                    {trip.is_editable && pendingDeliveries.length > 0 && (
                        <Card>
                            <CardHeader
                                title="Pending deliveries"
                                description="Not on any trip yet."
                                actions={
                                    <Button
                                        size="sm"
                                        disabled={selected.length === 0}
                                        onClick={() =>
                                            router.post(
                                                addDeliveries.url(trip.id),
                                                { delivery_ids: selected },
                                                {
                                                    preserveScroll: true,
                                                    onSuccess: () =>
                                                        setSelected([]),
                                                },
                                            )
                                        }
                                    >
                                        <Plus />
                                        Add {selected.length || ''} to trip
                                    </Button>
                                }
                            />
                            <ul className="divide-y divide-slate-100">
                                {pendingDeliveries.map((delivery) => (
                                    <li
                                        key={delivery.id}
                                        className="flex items-center justify-between gap-3 px-5 py-2.5 text-sm"
                                    >
                                        <Checkbox
                                            id={`pending-${delivery.id}`}
                                            label={`${delivery.number} · ${delivery.customer}`}
                                            description={delivery.sale}
                                            checked={selected.includes(
                                                delivery.id,
                                            )}
                                            onChange={(e) =>
                                                setSelected(
                                                    e.target.checked
                                                        ? [
                                                              ...selected,
                                                              delivery.id,
                                                          ]
                                                        : selected.filter(
                                                              (id) =>
                                                                  id !==
                                                                  delivery.id,
                                                          ),
                                                )
                                            }
                                        />
                                        <span className="tabular-nums">
                                            {formatMoney(delivery.amount)}
                                        </span>
                                    </li>
                                ))}
                            </ul>
                        </Card>
                    )}

                    <Card>
                        <CardHeader
                            title="Stops"
                            description="Visiting order for the driver."
                        />
                        {stops.length === 0 ? (
                            <p className="p-5 text-sm text-slate-500">
                                No stops yet. Stops are added from the route and
                                for each delivery's customer.
                            </p>
                        ) : (
                            <ol className="divide-y divide-slate-100">
                                {stops.map((stop, position) => (
                                    <li
                                        key={stop.id}
                                        className="flex items-center gap-3 px-4 py-2.5"
                                    >
                                        <span className="flex size-6 shrink-0 items-center justify-center rounded-full bg-slate-100 text-xs font-semibold">
                                            {position + 1}
                                        </span>
                                        <div className="min-w-0 flex-1">
                                            <p className="truncate text-sm font-medium">
                                                {stop.customer}
                                            </p>
                                            <p className="truncate text-xs text-slate-500">
                                                {[stop.address, stop.phone]
                                                    .filter(Boolean)
                                                    .join(' · ')}
                                                {stop.checked_in_at &&
                                                    ` · checked in ${formatDateTime(stop.checked_in_at)}`}
                                                {stop.notes &&
                                                    ` · ${stop.notes}`}
                                            </p>
                                        </div>
                                        <Badge tone={stopTones[stop.status]}>
                                            {stop.status_label}
                                        </Badge>
                                        {trip.status !== 'completed' &&
                                            trip.status !== 'cancelled' && (
                                                <>
                                                    <Button
                                                        variant="ghost"
                                                        size="icon"
                                                        aria-label="Move up"
                                                        disabled={
                                                            position === 0
                                                        }
                                                        onClick={() =>
                                                            moveStop(
                                                                position,
                                                                -1,
                                                            )
                                                        }
                                                    >
                                                        <ArrowUp />
                                                    </Button>
                                                    <Button
                                                        variant="ghost"
                                                        size="icon"
                                                        aria-label="Move down"
                                                        disabled={
                                                            position ===
                                                            stops.length - 1
                                                        }
                                                        onClick={() =>
                                                            moveStop(
                                                                position,
                                                                1,
                                                            )
                                                        }
                                                    >
                                                        <ArrowDown />
                                                    </Button>
                                                </>
                                            )}
                                    </li>
                                ))}
                            </ol>
                        )}
                    </Card>
                </div>

                <div className="flex flex-col gap-6">
                    <Card>
                        <CardHeader
                            title="Crew and vehicle"
                            actions={
                                trip.is_editable && (
                                    <Button
                                        variant="ghost"
                                        size="sm"
                                        onClick={() => setEditing(!editing)}
                                    >
                                        {editing ? 'Close' : 'Edit'}
                                    </Button>
                                )
                            }
                        />
                        <CardBody>
                            {editing ? (
                                <form
                                    onSubmit={saveDetails}
                                    className="flex flex-col gap-4"
                                >
                                    <TripFields
                                        data={form.data}
                                        setData={form.setData}
                                        errors={form.errors}
                                        options={options}
                                        showRoute={false}
                                    />
                                    <Button
                                        type="submit"
                                        disabled={form.processing}
                                    >
                                        Save
                                    </Button>
                                </form>
                            ) : (
                                <dl className="grid grid-cols-3 gap-y-2 text-sm">
                                    <dt className="text-slate-500">Vehicle</dt>
                                    <dd className="col-span-2">
                                        {trip.vehicle ?? '—'}
                                    </dd>
                                    <dt className="text-slate-500">Driver</dt>
                                    <dd className="col-span-2">
                                        {trip.driver ?? (
                                            <span className="text-amber-700">
                                                Not assigned
                                            </span>
                                        )}
                                    </dd>
                                    <dt className="text-slate-500">Helper</dt>
                                    <dd className="col-span-2">
                                        {trip.helper ?? '—'}
                                    </dd>
                                    <dt className="text-slate-500">Agent</dt>
                                    <dd className="col-span-2">
                                        {trip.sales_agent ?? '—'}
                                    </dd>
                                    {trip.notes && (
                                        <>
                                            <dt className="text-slate-500">
                                                Notes
                                            </dt>
                                            <dd className="col-span-2 whitespace-pre-line">
                                                {trip.notes}
                                            </dd>
                                        </>
                                    )}
                                </dl>
                            )}
                        </CardBody>
                    </Card>
                    <Card>
                        <CardHeader title="Map" />
                        <CardBody>
                            <StopMap
                                stops={stops.map((stop) => ({
                                    key: stop.id,
                                    label: stop.customer,
                                    latitude: stop.latitude,
                                    longitude: stop.longitude,
                                    done: stop.status === 'visited',
                                }))}
                            />
                        </CardBody>
                    </Card>
                </div>
            </div>
        </>
    );
}
