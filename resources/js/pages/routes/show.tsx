import { router, useForm } from '@inertiajs/react';
import {
    ArrowDown,
    ArrowUp,
    GripVertical,
    Save,
    Sparkles,
    Trash2,
} from 'lucide-react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import { StopMap } from '@/components/distribution/stop-map';
import { PageHeader } from '@/components/page-header';
import { CustomerPicker } from '@/components/sales/customer-picker';
import { Button } from '@/components/ui/button';
import { Card, CardBody, CardHeader } from '@/components/ui/card';
import { Field } from '@/components/ui/field';
import { Checkbox, Input, Select } from '@/components/ui/input';
import { cn } from '@/lib/utils';
import { index, optimize, update } from '@/routes/delivery-routes';
import { update as updateStops } from '@/routes/delivery-routes/stops';
import { VisitDays } from '@/components/distribution/visit-days';
import type { IdName } from '@/types';

type Stop = {
    customer_id: number;
    code: string;
    name: string;
    address: string | null;
    area: string | null;
    latitude: number | null;
    longitude: number | null;
};

type RouteDetails = {
    id: number;
    code: string;
    name: string;
    territory_id: number | null;
    visit_days: number[];
    notes: string | null;
    is_active: boolean;
};

export default function RouteShow({
    route,
    stops: savedStops,
    distanceKm,
    territories,
}: {
    route: RouteDetails;
    stops: Stop[];
    distanceKm: number;
    territories: IdName[];
}) {
    const [stops, setStops] = useState<Stop[]>(savedStops);
    const [dragIndex, setDragIndex] = useState<number | null>(null);
    const [saving, setSaving] = useState(false);
    const dirty =
        stops.map((stop) => stop.customer_id).join(',') !==
        savedStops.map((stop) => stop.customer_id).join(',');
    const details = useForm({
        code: route.code,
        name: route.name,
        territory_id: route.territory_id ?? ('' as number | ''),
        visit_days: route.visit_days,
        notes: route.notes ?? '',
        is_active: route.is_active,
    });

    function move(from: number, to: number) {
        if (to < 0 || to >= stops.length) {
            return;
        }

        const next = [...stops];
        const [moved] = next.splice(from, 1);
        next.splice(to, 0, moved);
        setStops(next);
    }

    function saveStops() {
        router.put(
            updateStops.url(route.id),
            { customer_ids: stops.map((stop) => stop.customer_id) },
            {
                preserveScroll: true,
                onStart: () => setSaving(true),
                onFinish: () => setSaving(false),
                onSuccess: (page) =>
                    setStops(
                        (page.props as unknown as { stops: Stop[] }).stops,
                    ),
            },
        );
    }

    function suggestOrder() {
        router.post(
            optimize.url(route.id),
            {},
            {
                preserveScroll: true,
                onSuccess: (page) =>
                    setStops(
                        (page.props as unknown as { stops: Stop[] }).stops,
                    ),
            },
        );
    }

    function saveDetails(event: FormEvent) {
        event.preventDefault();
        details.put(update.url(route.id), { preserveScroll: true });
    }

    return (
        <>
            <PageHeader
                title={`${route.name}`}
                description={`${route.code} · ${stops.length} stops · about ${distanceKm} km straight-line`}
                backHref={index.url()}
            />

            <div className="grid gap-6 lg:grid-cols-5">
                <div className="flex flex-col gap-6 lg:col-span-3">
                    <Card>
                        <CardHeader
                            title="Stops in visiting order"
                            description="Drag to reorder, or let the system suggest an order by distance."
                            actions={
                                <div className="flex gap-2">
                                    <Button
                                        variant="outline"
                                        size="sm"
                                        onClick={suggestOrder}
                                        disabled={dirty || stops.length < 3}
                                    >
                                        <Sparkles />
                                        Suggest order
                                    </Button>
                                    <Button
                                        size="sm"
                                        onClick={saveStops}
                                        disabled={!dirty || saving}
                                    >
                                        <Save />
                                        Save stops
                                    </Button>
                                </div>
                            }
                        />
                        <div className="border-b border-slate-100 p-4">
                            <CustomerPicker
                                value={null}
                                placeholder="Add a customer to this route"
                                onChange={(customer) => {
                                    if (
                                        customer &&
                                        !stops.some(
                                            (stop) =>
                                                stop.customer_id ===
                                                customer.id,
                                        )
                                    ) {
                                        setStops([
                                            ...stops,
                                            {
                                                customer_id: customer.id,
                                                code: customer.code,
                                                name: customer.name,
                                                address: null,
                                                area: null,
                                                latitude: null,
                                                longitude: null,
                                            },
                                        ]);
                                    }
                                }}
                            />
                            {dirty && (
                                <p className="mt-2 text-xs text-amber-700">
                                    Unsaved changes. New customers show on the
                                    map after saving.
                                </p>
                            )}
                        </div>
                        {stops.length === 0 ? (
                            <p className="p-5 text-sm text-slate-500">
                                No stops yet.
                            </p>
                        ) : (
                            <ol className="divide-y divide-slate-100">
                                {stops.map((stop, position) => (
                                    <li
                                        key={stop.customer_id}
                                        draggable
                                        onDragStart={() =>
                                            setDragIndex(position)
                                        }
                                        onDragOver={(event) =>
                                            event.preventDefault()
                                        }
                                        onDrop={() => {
                                            if (dragIndex !== null) {
                                                move(dragIndex, position);
                                            }

                                            setDragIndex(null);
                                        }}
                                        className={cn(
                                            'flex items-center gap-3 px-4 py-2.5',
                                            dragIndex === position &&
                                                'bg-primary-soft',
                                        )}
                                    >
                                        <GripVertical className="size-4 shrink-0 cursor-grab text-slate-300" />
                                        <span className="flex size-6 shrink-0 items-center justify-center rounded-full bg-slate-100 text-xs font-semibold">
                                            {position + 1}
                                        </span>
                                        <div className="min-w-0 flex-1">
                                            <p className="truncate text-sm font-medium text-slate-900">
                                                {stop.name}
                                            </p>
                                            <p className="truncate text-xs text-slate-500">
                                                {[
                                                    stop.code,
                                                    stop.area,
                                                    stop.address,
                                                ]
                                                    .filter(Boolean)
                                                    .join(' · ')}
                                                {stop.latitude === null && (
                                                    <span className="ml-1 text-amber-700">
                                                        · no map location
                                                    </span>
                                                )}
                                            </p>
                                        </div>
                                        <Button
                                            variant="ghost"
                                            size="icon"
                                            aria-label="Move up"
                                            onClick={() =>
                                                move(position, position - 1)
                                            }
                                            disabled={position === 0}
                                        >
                                            <ArrowUp />
                                        </Button>
                                        <Button
                                            variant="ghost"
                                            size="icon"
                                            aria-label="Move down"
                                            onClick={() =>
                                                move(position, position + 1)
                                            }
                                            disabled={
                                                position === stops.length - 1
                                            }
                                        >
                                            <ArrowDown />
                                        </Button>
                                        <Button
                                            variant="ghost"
                                            size="icon"
                                            aria-label="Remove stop"
                                            className="text-slate-400 hover:text-red-600"
                                            onClick={() =>
                                                setStops(
                                                    stops.filter(
                                                        (other) =>
                                                            other.customer_id !==
                                                            stop.customer_id,
                                                    ),
                                                )
                                            }
                                        >
                                            <Trash2 />
                                        </Button>
                                    </li>
                                ))}
                            </ol>
                        )}
                    </Card>
                </div>

                <div className="flex flex-col gap-6 lg:col-span-2">
                    <Card>
                        <CardHeader title="Map" />
                        <CardBody>
                            <StopMap
                                stops={stops.map((stop) => ({
                                    key: stop.customer_id,
                                    label: stop.name,
                                    latitude: stop.latitude,
                                    longitude: stop.longitude,
                                }))}
                            />
                        </CardBody>
                    </Card>
                    <Card>
                        <CardHeader title="Route details" />
                        <CardBody>
                            <form
                                onSubmit={saveDetails}
                                className="flex flex-col gap-4"
                            >
                                <div className="grid grid-cols-2 gap-3">
                                    <Field
                                        label="Code"
                                        error={details.errors.code}
                                    >
                                        <Input
                                            value={details.data.code}
                                            onChange={(e) =>
                                                details.setData(
                                                    'code',
                                                    e.target.value,
                                                )
                                            }
                                        />
                                    </Field>
                                    <Field label="Territory">
                                        <Select
                                            value={details.data.territory_id}
                                            onChange={(e) =>
                                                details.setData(
                                                    'territory_id',
                                                    e.target.value
                                                        ? Number(e.target.value)
                                                        : '',
                                                )
                                            }
                                        >
                                            <option value="">None</option>
                                            {territories.map((territory) => (
                                                <option
                                                    key={territory.id}
                                                    value={territory.id}
                                                >
                                                    {territory.name}
                                                </option>
                                            ))}
                                        </Select>
                                    </Field>
                                </div>
                                <Field label="Name" error={details.errors.name}>
                                    <Input
                                        value={details.data.name}
                                        onChange={(e) =>
                                            details.setData(
                                                'name',
                                                e.target.value,
                                            )
                                        }
                                    />
                                </Field>
                                <Field label="Visit days">
                                    <VisitDays
                                        value={details.data.visit_days}
                                        onChange={(days) =>
                                            details.setData('visit_days', days)
                                        }
                                    />
                                </Field>
                                <Checkbox
                                    id="is_active"
                                    label="Active"
                                    checked={details.data.is_active}
                                    onChange={(e) =>
                                        details.setData(
                                            'is_active',
                                            e.target.checked,
                                        )
                                    }
                                />
                                <Button
                                    type="submit"
                                    variant="outline"
                                    disabled={details.processing}
                                >
                                    Save details
                                </Button>
                            </form>
                        </CardBody>
                    </Card>
                </div>
            </div>
        </>
    );
}
