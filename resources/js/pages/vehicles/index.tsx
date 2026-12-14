import { Link, useForm } from '@inertiajs/react';
import { Pencil, Plus, Truck } from 'lucide-react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import { EmptyState } from '@/components/empty-state';
import { PageHeader } from '@/components/page-header';
import { Badge, StatusBadge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Dialog } from '@/components/ui/dialog';
import { Field } from '@/components/ui/field';
import { Checkbox, Input, Select } from '@/components/ui/input';
import { Table, TBody, TD, TH, THead, TR } from '@/components/ui/table';
import { show, store, update } from '@/routes/vehicles';
import type { Option } from '@/types';

type VehicleRow = {
    id: number;
    plate_number: string;
    name: string;
    type: string;
    type_label: string;
    capacity_kg: number | null;
    odometer_km: number;
    registration_expires_on: string | null;
    insurance_expires_on: string | null;
    is_active: boolean;
    warehouse: string | null;
    alerts: { label: string; status: string; detail: string }[];
};

function VehicleDialog({
    vehicle,
    types,
    open,
    onClose,
}: {
    vehicle: VehicleRow | null;
    types: Option[];
    open: boolean;
    onClose: () => void;
}) {
    const { data, setData, post, put, processing, errors } = useForm({
        plate_number: vehicle?.plate_number ?? '',
        name: vehicle?.name ?? '',
        type: vehicle?.type ?? 'van',
        capacity_kg: vehicle?.capacity_kg ? String(vehicle.capacity_kg) : '',
        odometer_km: vehicle ? String(vehicle.odometer_km) : '',
        registration_expires_on: vehicle?.registration_expires_on ?? '',
        insurance_expires_on: vehicle?.insurance_expires_on ?? '',
        is_active: vehicle?.is_active ?? true,
    });

    function submit(event: FormEvent) {
        event.preventDefault();
        const options = { preserveScroll: true, onSuccess: onClose };

        if (vehicle) {
            put(update.url(vehicle.id), options);
        } else {
            post(store.url(), options);
        }
    }

    return (
        <Dialog
            open={open}
            onClose={onClose}
            title={vehicle ? 'Edit vehicle' : 'New vehicle'}
        >
            <form onSubmit={submit} className="grid gap-4 sm:grid-cols-2">
                <Field
                    label="Plate number"
                    error={errors.plate_number}
                    required
                >
                    <Input
                        value={data.plate_number}
                        onChange={(e) =>
                            setData(
                                'plate_number',
                                e.target.value.toUpperCase(),
                            )
                        }
                    />
                </Field>
                <Field label="Type" error={errors.type}>
                    <Select
                        value={data.type}
                        onChange={(e) => setData('type', e.target.value)}
                    >
                        {types.map((type) => (
                            <option key={type.value} value={type.value}>
                                {type.label}
                            </option>
                        ))}
                    </Select>
                </Field>
                <Field label="Name" error={errors.name} required>
                    <Input
                        value={data.name}
                        onChange={(e) => setData('name', e.target.value)}
                        placeholder="L300 van"
                    />
                </Field>
                <Field label="Capacity (kg)" error={errors.capacity_kg}>
                    <Input
                        type="number"
                        min="0"
                        value={data.capacity_kg}
                        onChange={(e) => setData('capacity_kg', e.target.value)}
                    />
                </Field>
                <Field label="Odometer (km)" error={errors.odometer_km}>
                    <Input
                        type="number"
                        min="0"
                        value={data.odometer_km}
                        onChange={(e) => setData('odometer_km', e.target.value)}
                    />
                </Field>
                <div />
                <Field
                    label="Registration expires"
                    error={errors.registration_expires_on}
                >
                    <Input
                        type="date"
                        value={data.registration_expires_on}
                        onChange={(e) =>
                            setData('registration_expires_on', e.target.value)
                        }
                    />
                </Field>
                <Field
                    label="Insurance expires"
                    error={errors.insurance_expires_on}
                >
                    <Input
                        type="date"
                        value={data.insurance_expires_on}
                        onChange={(e) =>
                            setData('insurance_expires_on', e.target.value)
                        }
                    />
                </Field>
                <Checkbox
                    id="is_active"
                    label="Active"
                    className="sm:col-span-2"
                    checked={data.is_active}
                    onChange={(e) => setData('is_active', e.target.checked)}
                />
                <div className="flex justify-end gap-2 sm:col-span-2">
                    <Button variant="outline" onClick={onClose}>
                        Cancel
                    </Button>
                    <Button type="submit" disabled={processing}>
                        Save
                    </Button>
                </div>
            </form>
        </Dialog>
    );
}

export default function VehiclesIndex({
    vehicles,
    types,
}: {
    vehicles: VehicleRow[];
    types: Option[];
}) {
    const [editing, setEditing] = useState<VehicleRow | null>(null);
    const [open, setOpen] = useState(false);
    const [key, setKey] = useState(0);

    function openDialog(vehicle: VehicleRow | null) {
        setEditing(vehicle);
        setKey((value) => value + 1);
        setOpen(true);
    }

    return (
        <>
            <PageHeader
                title="Vehicles"
                description="Delivery vehicles, their maintenance and fuel. Link a van warehouse to a vehicle on the warehouse form to track stock on board."
                actions={
                    <Button onClick={() => openDialog(null)}>
                        <Plus />
                        New vehicle
                    </Button>
                }
            />
            <Card>
                {vehicles.length === 0 ? (
                    <EmptyState icon={Truck} title="No vehicles yet" />
                ) : (
                    <Table>
                        <THead>
                            <tr>
                                <TH>Vehicle</TH>
                                <TH>Type</TH>
                                <TH className="text-right">Capacity</TH>
                                <TH className="text-right">Odometer</TH>
                                <TH>Maintenance</TH>
                                <TH>Van stock</TH>
                                <TH>Status</TH>
                                <TH className="w-12" />
                            </tr>
                        </THead>
                        <TBody>
                            {vehicles.map((vehicle) => (
                                <TR key={vehicle.id}>
                                    <TD>
                                        <Link
                                            href={show.url(vehicle.id)}
                                            className="font-medium text-primary hover:underline"
                                        >
                                            {vehicle.plate_number}
                                        </Link>
                                        <p className="text-xs text-slate-500">
                                            {vehicle.name}
                                        </p>
                                    </TD>
                                    <TD>{vehicle.type_label}</TD>
                                    <TD className="text-right tabular-nums">
                                        {vehicle.capacity_kg
                                            ? `${vehicle.capacity_kg.toLocaleString()} kg`
                                            : '—'}
                                    </TD>
                                    <TD className="text-right tabular-nums">
                                        {vehicle.odometer_km.toLocaleString()}{' '}
                                        km
                                    </TD>
                                    <TD>
                                        {vehicle.alerts.length === 0 ? (
                                            <Badge tone="green">
                                                Up to date
                                            </Badge>
                                        ) : (
                                            <div className="flex flex-wrap gap-1">
                                                {vehicle.alerts.map((alert) => (
                                                    <Badge
                                                        key={alert.label}
                                                        tone={
                                                            alert.status ===
                                                            'overdue'
                                                                ? 'red'
                                                                : 'amber'
                                                        }
                                                    >
                                                        {alert.label}
                                                    </Badge>
                                                ))}
                                            </div>
                                        )}
                                    </TD>
                                    <TD>
                                        {vehicle.warehouse ?? (
                                            <span className="text-slate-400">
                                                Not linked
                                            </span>
                                        )}
                                    </TD>
                                    <TD>
                                        <StatusBadge
                                            active={vehicle.is_active}
                                        />
                                    </TD>
                                    <TD>
                                        <Button
                                            variant="ghost"
                                            size="icon"
                                            aria-label="Edit"
                                            onClick={() => openDialog(vehicle)}
                                        >
                                            <Pencil />
                                        </Button>
                                    </TD>
                                </TR>
                            ))}
                        </TBody>
                    </Table>
                )}
            </Card>
            <VehicleDialog
                key={key}
                vehicle={editing}
                types={types}
                open={open}
                onClose={() => setOpen(false)}
            />
        </>
    );
}
