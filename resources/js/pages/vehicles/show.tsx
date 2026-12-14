import { useForm } from '@inertiajs/react';
import { Fuel, Pencil, Plus, Wrench } from 'lucide-react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import { ConfirmDelete } from '@/components/confirm-delete';
import { EmptyState } from '@/components/empty-state';
import {
    emptyExpensePosting,
    ExpensePostingFields,
} from '@/components/fleet/expense-posting-fields';
import { PageHeader } from '@/components/page-header';
import type { BadgeTone } from '@/components/ui/badge';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardHeader } from '@/components/ui/card';
import { Dialog } from '@/components/ui/dialog';
import { Field } from '@/components/ui/field';
import { Checkbox, Input, Select, Textarea } from '@/components/ui/input';
import { Table, TBody, TD, TH, THead, TR } from '@/components/ui/table';
import { formatMoney } from '@/lib/format';
import { destroy as destroyFuel } from '@/routes/fuel-logs';
import {
    destroy as destroySchedule,
    update as updateSchedule,
} from '@/routes/maintenance-schedules';
import { destroy as destroyService } from '@/routes/vehicle-services';
import { index as vehiclesIndex } from '@/routes/vehicles';
import { store as storeFuel } from '@/routes/vehicles/fuel';
import { store as storeSchedule } from '@/routes/vehicles/schedules';
import { store as storeService } from '@/routes/vehicles/services';
import type { IdName, Option } from '@/types';

type Vehicle = {
    id: number;
    plate_number: string;
    name: string;
    type_label: string;
    odometer_km: number;
    registration_expires_on: string | null;
    insurance_expires_on: string | null;
    warehouse: string | null;
    is_active: boolean;
};

type Alert = { kind: string; label: string; status: string; detail: string };

type Schedule = {
    id: number;
    name: string;
    interval_km: number | null;
    interval_days: number | null;
    last_done_on: string | null;
    last_done_km: number | null;
    is_active: boolean;
    status: string;
    due: string;
};

type ServiceRow = {
    id: number;
    service_date: string;
    odometer_km: number | null;
    description: string;
    schedule: string | null;
    vendor: string | null;
    cost: string;
    expense: string | null;
    notes: string | null;
    user: string;
};

type FuelRow = {
    id: number;
    fuel_date: string;
    odometer_km: number;
    distance_km: number | null;
    liters: string;
    amount: string;
    km_per_liter: number | null;
    station: string | null;
    driver: string | null;
};

type Costs = {
    service_year: string;
    fuel_year: string;
    service_total: string;
    fuel_total: string;
    liters_year: string;
};

const statusTone: Record<string, BadgeTone> = {
    ok: 'green',
    due_soon: 'amber',
    overdue: 'red',
    never: 'gray',
};

const statusLabel: Record<string, string> = {
    ok: 'OK',
    due_soon: 'Due soon',
    overdue: 'Overdue',
    never: 'No record',
};

const today = () => new Date().toISOString().slice(0, 10);

function ScheduleDialog({
    vehicleId,
    schedule,
    open,
    onClose,
}: {
    vehicleId: number;
    schedule: Schedule | null;
    open: boolean;
    onClose: () => void;
}) {
    const { data, setData, post, put, processing, errors } = useForm({
        name: schedule?.name ?? '',
        interval_km: schedule?.interval_km ? String(schedule.interval_km) : '',
        interval_days: schedule?.interval_days
            ? String(schedule.interval_days)
            : '',
        last_done_on: schedule?.last_done_on ?? '',
        last_done_km: schedule?.last_done_km
            ? String(schedule.last_done_km)
            : '',
        is_active: schedule?.is_active ?? true,
    });

    function submit(event: FormEvent) {
        event.preventDefault();
        const options = { preserveScroll: true, onSuccess: onClose };

        if (schedule) {
            put(updateSchedule.url(schedule.id), options);
        } else {
            post(storeSchedule.url(vehicleId), options);
        }
    }

    return (
        <Dialog
            open={open}
            onClose={onClose}
            title={schedule ? 'Edit maintenance item' : 'New maintenance item'}
            description="Due at whichever comes first: the distance or the time since it was last done."
        >
            <form onSubmit={submit} className="grid gap-4 sm:grid-cols-2">
                <Field
                    label="Name"
                    error={errors.name}
                    required
                    className="sm:col-span-2"
                >
                    <Input
                        value={data.name}
                        onChange={(e) => setData('name', e.target.value)}
                        placeholder="Change oil"
                    />
                </Field>
                <Field label="Every (km)" error={errors.interval_km}>
                    <Input
                        type="number"
                        min="1"
                        value={data.interval_km}
                        onChange={(e) => setData('interval_km', e.target.value)}
                        placeholder="5000"
                    />
                </Field>
                <Field label="Every (days)" error={errors.interval_days}>
                    <Input
                        type="number"
                        min="1"
                        value={data.interval_days}
                        onChange={(e) =>
                            setData('interval_days', e.target.value)
                        }
                        placeholder="90"
                    />
                </Field>
                <Field
                    label="Last done on"
                    error={errors.last_done_on}
                    hint="Recording a service updates this."
                >
                    <Input
                        type="date"
                        value={data.last_done_on}
                        onChange={(e) =>
                            setData('last_done_on', e.target.value)
                        }
                    />
                </Field>
                <Field label="Last done at (km)" error={errors.last_done_km}>
                    <Input
                        type="number"
                        min="0"
                        value={data.last_done_km}
                        onChange={(e) =>
                            setData('last_done_km', e.target.value)
                        }
                    />
                </Field>
                <Checkbox
                    id="schedule_active"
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

function ServiceDialog({
    vehicle,
    schedules,
    preset,
    categories,
    methods,
    open,
    onClose,
}: {
    vehicle: Vehicle;
    schedules: Schedule[];
    preset: Schedule | null;
    categories: IdName[];
    methods: Option[];
    open: boolean;
    onClose: () => void;
}) {
    const { data, setData, post, processing, errors } = useForm({
        maintenance_schedule_id: preset ? String(preset.id) : '',
        service_date: today(),
        odometer_km: String(vehicle.odometer_km || ''),
        description: preset?.name ?? '',
        vendor: '',
        cost: '',
        notes: '',
        ...emptyExpensePosting,
    });

    function submit(event: FormEvent) {
        event.preventDefault();
        post(storeService.url(vehicle.id), {
            preserveScroll: true,
            onSuccess: onClose,
        });
    }

    return (
        <Dialog
            open={open}
            onClose={onClose}
            title="Record service"
            className="max-w-2xl"
        >
            <form onSubmit={submit} className="grid gap-4 sm:grid-cols-2">
                <Field
                    label="Maintenance item"
                    error={errors.maintenance_schedule_id}
                    hint="Leave blank for a repair that is not on a schedule."
                >
                    <Select
                        value={data.maintenance_schedule_id}
                        onChange={(e) => {
                            const schedule = schedules.find(
                                (item) => String(item.id) === e.target.value,
                            );
                            setData((current) => ({
                                ...current,
                                maintenance_schedule_id: e.target.value,
                                description:
                                    current.description || schedule?.name || '',
                            }));
                        }}
                    >
                        <option value="">Unscheduled repair</option>
                        {schedules.map((schedule) => (
                            <option key={schedule.id} value={schedule.id}>
                                {schedule.name}
                            </option>
                        ))}
                    </Select>
                </Field>
                <Field label="Date" error={errors.service_date} required>
                    <Input
                        type="date"
                        value={data.service_date}
                        onChange={(e) =>
                            setData('service_date', e.target.value)
                        }
                    />
                </Field>
                <Field
                    label="Work done"
                    error={errors.description}
                    required
                    className="sm:col-span-2"
                >
                    <Input
                        value={data.description}
                        onChange={(e) => setData('description', e.target.value)}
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
                <Field label="Shop / vendor" error={errors.vendor}>
                    <Input
                        value={data.vendor}
                        onChange={(e) => setData('vendor', e.target.value)}
                    />
                </Field>
                <Field label="Cost" error={errors.cost} required>
                    <Input
                        type="number"
                        min="0"
                        step="0.01"
                        value={data.cost}
                        onChange={(e) => setData('cost', e.target.value)}
                    />
                </Field>
                <Field label="Notes" error={errors.notes}>
                    <Textarea
                        rows={1}
                        value={data.notes}
                        onChange={(e) => setData('notes', e.target.value)}
                    />
                </Field>
                <ExpensePostingFields
                    data={data}
                    errors={errors}
                    onChange={(key, value) =>
                        setData((current) => ({ ...current, [key]: value }))
                    }
                    categories={categories}
                    methods={methods}
                />
                <div className="flex justify-end gap-2 sm:col-span-2">
                    <Button variant="outline" onClick={onClose}>
                        Cancel
                    </Button>
                    <Button type="submit" disabled={processing}>
                        Save service
                    </Button>
                </div>
            </form>
        </Dialog>
    );
}

function FuelDialog({
    vehicle,
    agents,
    categories,
    methods,
    open,
    onClose,
}: {
    vehicle: Vehicle;
    agents: IdName[];
    categories: IdName[];
    methods: Option[];
    open: boolean;
    onClose: () => void;
}) {
    const { data, setData, post, processing, errors } = useForm({
        agent_id: '',
        fuel_date: today(),
        odometer_km: '',
        liters: '',
        amount: '',
        station: '',
        ...emptyExpensePosting,
    });

    function submit(event: FormEvent) {
        event.preventDefault();
        post(storeFuel.url(vehicle.id), {
            preserveScroll: true,
            onSuccess: onClose,
        });
    }

    return (
        <Dialog
            open={open}
            onClose={onClose}
            title="Log fill-up"
            description="Fill the tank each time so the km/L figure is accurate."
            className="max-w-2xl"
        >
            <form onSubmit={submit} className="grid gap-4 sm:grid-cols-2">
                <Field label="Date" error={errors.fuel_date} required>
                    <Input
                        type="date"
                        value={data.fuel_date}
                        onChange={(e) => setData('fuel_date', e.target.value)}
                    />
                </Field>
                <Field label="Driver" error={errors.agent_id}>
                    <Select
                        value={data.agent_id}
                        onChange={(e) => setData('agent_id', e.target.value)}
                    >
                        <option value="">—</option>
                        {agents.map((agent) => (
                            <option key={agent.id} value={agent.id}>
                                {agent.name}
                            </option>
                        ))}
                    </Select>
                </Field>
                <Field
                    label="Odometer (km)"
                    error={errors.odometer_km}
                    hint={`Currently ${vehicle.odometer_km.toLocaleString()} km`}
                    required
                >
                    <Input
                        type="number"
                        min="1"
                        value={data.odometer_km}
                        onChange={(e) => setData('odometer_km', e.target.value)}
                    />
                </Field>
                <Field label="Station" error={errors.station}>
                    <Input
                        value={data.station}
                        onChange={(e) => setData('station', e.target.value)}
                    />
                </Field>
                <Field label="Liters" error={errors.liters} required>
                    <Input
                        type="number"
                        min="0"
                        step="0.01"
                        value={data.liters}
                        onChange={(e) => setData('liters', e.target.value)}
                    />
                </Field>
                <Field label="Amount" error={errors.amount} required>
                    <Input
                        type="number"
                        min="0"
                        step="0.01"
                        value={data.amount}
                        onChange={(e) => setData('amount', e.target.value)}
                    />
                </Field>
                <ExpensePostingFields
                    data={data}
                    errors={errors}
                    onChange={(key, value) =>
                        setData((current) => ({ ...current, [key]: value }))
                    }
                    categories={categories}
                    methods={methods}
                />
                <div className="flex justify-end gap-2 sm:col-span-2">
                    <Button variant="outline" onClick={onClose}>
                        Cancel
                    </Button>
                    <Button type="submit" disabled={processing}>
                        Save fill-up
                    </Button>
                </div>
            </form>
        </Dialog>
    );
}

function Stat({ label, value }: { label: string; value: string }) {
    return (
        <Card className="p-4">
            <p className="text-xs font-medium tracking-wide text-slate-500 uppercase">
                {label}
            </p>
            <p className="mt-1 text-lg font-semibold text-slate-900 tabular-nums">
                {value}
            </p>
        </Card>
    );
}

export default function VehicleShow({
    vehicle,
    alerts,
    schedules,
    services,
    fuelLogs,
    costs,
    agents,
    expenseCategories,
    paymentMethods,
}: {
    vehicle: Vehicle;
    alerts: Alert[];
    schedules: Schedule[];
    services: ServiceRow[];
    fuelLogs: FuelRow[];
    costs: Costs;
    agents: IdName[];
    expenseCategories: IdName[];
    paymentMethods: Option[];
}) {
    const [dialog, setDialog] = useState<
        'schedule' | 'service' | 'fuel' | null
    >(null);
    const [editingSchedule, setEditingSchedule] = useState<Schedule | null>(
        null,
    );
    const [serviceFor, setServiceFor] = useState<Schedule | null>(null);
    const [key, setKey] = useState(0);

    function open(
        kind: 'schedule' | 'service' | 'fuel',
        schedule: Schedule | null = null,
    ) {
        setEditingSchedule(kind === 'schedule' ? schedule : null);
        setServiceFor(kind === 'service' ? schedule : null);
        setKey((value) => value + 1);
        setDialog(kind);
    }

    const close = () => setDialog(null);

    return (
        <>
            <PageHeader
                title={`${vehicle.plate_number} · ${vehicle.name}`}
                description={`${vehicle.type_label} · ${vehicle.odometer_km.toLocaleString()} km${vehicle.warehouse ? ` · Van stock: ${vehicle.warehouse}` : ''}`}
                backHref={vehiclesIndex.url()}
                actions={
                    <>
                        <Button variant="outline" onClick={() => open('fuel')}>
                            <Fuel />
                            Log fill-up
                        </Button>
                        <Button onClick={() => open('service')}>
                            <Wrench />
                            Record service
                        </Button>
                    </>
                }
            />

            {alerts.length > 0 && (
                <Card className="mb-6 border-amber-200 bg-amber-50/50 p-4">
                    <p className="mb-2 text-sm font-semibold text-amber-900">
                        Needs attention
                    </p>
                    <ul className="space-y-1 text-sm">
                        {alerts.map((alert) => (
                            <li
                                key={`${alert.kind}-${alert.label}`}
                                className="flex flex-wrap items-center gap-2"
                            >
                                <Badge tone={statusTone[alert.status]}>
                                    {statusLabel[alert.status]}
                                </Badge>
                                <span className="font-medium text-slate-800">
                                    {alert.label}
                                </span>
                                <span className="text-slate-500">
                                    {alert.detail}
                                </span>
                            </li>
                        ))}
                    </ul>
                </Card>
            )}

            <div className="mb-6 grid grid-cols-2 gap-4 lg:grid-cols-4">
                <Stat
                    label="Service this year"
                    value={formatMoney(costs.service_year)}
                />
                <Stat
                    label="Fuel this year"
                    value={formatMoney(costs.fuel_year)}
                />
                <Stat
                    label="Liters this year"
                    value={`${Number(costs.liters_year).toLocaleString()} L`}
                />
                <Stat
                    label="Documents"
                    value={
                        [
                            vehicle.registration_expires_on &&
                                `Reg. ${vehicle.registration_expires_on}`,
                            vehicle.insurance_expires_on &&
                                `Ins. ${vehicle.insurance_expires_on}`,
                        ]
                            .filter(Boolean)
                            .join(' · ') || 'Not set'
                    }
                />
            </div>

            <Card className="mb-6">
                <CardHeader
                    title="Maintenance schedule"
                    description="Recurring items and when they fall due."
                    actions={
                        <Button
                            size="sm"
                            variant="outline"
                            onClick={() => open('schedule')}
                        >
                            <Plus />
                            Add item
                        </Button>
                    }
                />
                {schedules.length === 0 ? (
                    <EmptyState
                        icon={Wrench}
                        title="No maintenance items"
                        description="Add items like oil changes, tire rotation or brake checks to get reminders."
                    />
                ) : (
                    <Table>
                        <THead>
                            <tr>
                                <TH>Item</TH>
                                <TH>Interval</TH>
                                <TH>Last done</TH>
                                <TH>Next due</TH>
                                <TH>Status</TH>
                                <TH className="w-40" />
                            </tr>
                        </THead>
                        <TBody>
                            {schedules.map((schedule) => (
                                <TR key={schedule.id}>
                                    <TD className="font-medium text-slate-900">
                                        {schedule.name}
                                        {!schedule.is_active && (
                                            <Badge className="ml-2">
                                                Inactive
                                            </Badge>
                                        )}
                                    </TD>
                                    <TD className="text-slate-600">
                                        {[
                                            schedule.interval_km &&
                                                `${schedule.interval_km.toLocaleString()} km`,
                                            schedule.interval_days &&
                                                `${schedule.interval_days} days`,
                                        ]
                                            .filter(Boolean)
                                            .join(' or ')}
                                    </TD>
                                    <TD className="text-slate-600">
                                        {schedule.last_done_on ?? '—'}
                                        {schedule.last_done_km !== null &&
                                            ` · ${schedule.last_done_km.toLocaleString()} km`}
                                    </TD>
                                    <TD className="text-slate-600">
                                        {schedule.due}
                                    </TD>
                                    <TD>
                                        <Badge
                                            tone={statusTone[schedule.status]}
                                        >
                                            {statusLabel[schedule.status]}
                                        </Badge>
                                    </TD>
                                    <TD>
                                        <div className="flex justify-end gap-1">
                                            <Button
                                                size="sm"
                                                variant="outline"
                                                onClick={() =>
                                                    open('service', schedule)
                                                }
                                            >
                                                Done
                                            </Button>
                                            <Button
                                                variant="ghost"
                                                size="icon"
                                                aria-label="Edit"
                                                onClick={() =>
                                                    open('schedule', schedule)
                                                }
                                            >
                                                <Pencil />
                                            </Button>
                                            <ConfirmDelete
                                                iconOnly
                                                url={destroySchedule.url(
                                                    schedule.id,
                                                )}
                                                title="Remove maintenance item"
                                                message={`Remove "${schedule.name}"? Service records already logged against it are kept.`}
                                                label="Remove"
                                            />
                                        </div>
                                    </TD>
                                </TR>
                            ))}
                        </TBody>
                    </Table>
                )}
            </Card>

            <div className="grid gap-6 xl:grid-cols-2">
                <Card>
                    <CardHeader
                        title="Service history"
                        description={`All time: ${formatMoney(costs.service_total)}`}
                    />
                    {services.length === 0 ? (
                        <EmptyState icon={Wrench} title="No services yet" />
                    ) : (
                        <Table>
                            <THead>
                                <tr>
                                    <TH>Date</TH>
                                    <TH>Work</TH>
                                    <TH className="text-right">Cost</TH>
                                    <TH className="w-12" />
                                </tr>
                            </THead>
                            <TBody>
                                {services.map((service) => (
                                    <TR key={service.id}>
                                        <TD className="whitespace-nowrap">
                                            {service.service_date}
                                            {service.odometer_km !== null && (
                                                <p className="text-xs text-slate-500">
                                                    {service.odometer_km.toLocaleString()}{' '}
                                                    km
                                                </p>
                                            )}
                                        </TD>
                                        <TD>
                                            <span className="font-medium text-slate-900">
                                                {service.description}
                                            </span>
                                            <p className="text-xs text-slate-500">
                                                {[
                                                    service.vendor,
                                                    service.expense &&
                                                        `Expense ${service.expense}`,
                                                    service.notes,
                                                ]
                                                    .filter(Boolean)
                                                    .join(' · ')}
                                            </p>
                                        </TD>
                                        <TD className="text-right tabular-nums">
                                            {formatMoney(service.cost)}
                                        </TD>
                                        <TD>
                                            <ConfirmDelete
                                                iconOnly
                                                url={destroyService.url(
                                                    service.id,
                                                )}
                                                title="Delete service record"
                                                message={
                                                    service.expense
                                                        ? `This also deletes expense ${service.expense}.`
                                                        : 'Delete this service record?'
                                                }
                                            />
                                        </TD>
                                    </TR>
                                ))}
                            </TBody>
                        </Table>
                    )}
                </Card>

                <Card>
                    <CardHeader
                        title="Fuel log"
                        description={`All time: ${formatMoney(costs.fuel_total)}`}
                    />
                    {fuelLogs.length === 0 ? (
                        <EmptyState icon={Fuel} title="No fill-ups yet" />
                    ) : (
                        <Table>
                            <THead>
                                <tr>
                                    <TH>Date</TH>
                                    <TH className="text-right">Odometer</TH>
                                    <TH className="text-right">Liters</TH>
                                    <TH className="text-right">km/L</TH>
                                    <TH className="text-right">Amount</TH>
                                    <TH className="w-12" />
                                </tr>
                            </THead>
                            <TBody>
                                {fuelLogs.map((log) => (
                                    <TR key={log.id}>
                                        <TD className="whitespace-nowrap">
                                            {log.fuel_date}
                                            {(log.driver || log.station) && (
                                                <p className="text-xs text-slate-500">
                                                    {[log.driver, log.station]
                                                        .filter(Boolean)
                                                        .join(' · ')}
                                                </p>
                                            )}
                                        </TD>
                                        <TD className="text-right tabular-nums">
                                            {log.odometer_km.toLocaleString()}
                                            {log.distance_km !== null && (
                                                <p className="text-xs text-slate-500">
                                                    +
                                                    {log.distance_km.toLocaleString()}{' '}
                                                    km
                                                </p>
                                            )}
                                        </TD>
                                        <TD className="text-right tabular-nums">
                                            {Number(log.liters).toFixed(2)}
                                        </TD>
                                        <TD className="text-right tabular-nums">
                                            {log.km_per_liter ?? '—'}
                                        </TD>
                                        <TD className="text-right tabular-nums">
                                            {formatMoney(log.amount)}
                                        </TD>
                                        <TD>
                                            <ConfirmDelete
                                                iconOnly
                                                url={destroyFuel.url(log.id)}
                                                title="Delete fill-up"
                                                message="Delete this fill-up? A linked expense is deleted too."
                                            />
                                        </TD>
                                    </TR>
                                ))}
                            </TBody>
                        </Table>
                    )}
                </Card>
            </div>

            <ScheduleDialog
                key={`schedule-${key}`}
                vehicleId={vehicle.id}
                schedule={editingSchedule}
                open={dialog === 'schedule'}
                onClose={close}
            />
            <ServiceDialog
                key={`service-${key}`}
                vehicle={vehicle}
                schedules={schedules.filter((schedule) => schedule.is_active)}
                preset={serviceFor}
                categories={expenseCategories}
                methods={paymentMethods}
                open={dialog === 'service'}
                onClose={close}
            />
            <FuelDialog
                key={`fuel-${key}`}
                vehicle={vehicle}
                agents={agents}
                categories={expenseCategories}
                methods={paymentMethods}
                open={dialog === 'fuel'}
                onClose={close}
            />
        </>
    );
}
