import { useForm } from '@inertiajs/react';
import { Pencil, Plus, Truck } from 'lucide-react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import { EmptyState } from '@/components/empty-state';
import { PageHeader } from '@/components/page-header';
import { StatusBadge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Dialog } from '@/components/ui/dialog';
import { Field } from '@/components/ui/field';
import { Checkbox, Input, Select } from '@/components/ui/input';
import { Table, TBody, TD, TH, THead, TR } from '@/components/ui/table';
import { store, update } from '@/routes/vehicles';
import type { Option } from '@/types';

type VehicleRow = {
    id: number;
    plate_number: string;
    name: string;
    type: string;
    type_label: string;
    capacity_kg: number | null;
    is_active: boolean;
    warehouse: string | null;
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
                description="Delivery vehicles. Link a van warehouse to a vehicle on the warehouse form to track stock on board."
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
                                <TH>Van stock</TH>
                                <TH>Status</TH>
                                <TH className="w-12" />
                            </tr>
                        </THead>
                        <TBody>
                            {vehicles.map((vehicle) => (
                                <TR key={vehicle.id}>
                                    <TD>
                                        <span className="font-medium text-slate-900">
                                            {vehicle.plate_number}
                                        </span>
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
