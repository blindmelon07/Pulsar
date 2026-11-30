import { Link, useForm } from '@inertiajs/react';
import { Plus, Route as RouteIcon } from 'lucide-react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import { VisitDays, WEEKDAYS } from '@/components/distribution/visit-days';
import { EmptyState } from '@/components/empty-state';
import { PageHeader } from '@/components/page-header';
import { Badge, StatusBadge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Dialog } from '@/components/ui/dialog';
import { Field } from '@/components/ui/field';
import { Input, Select } from '@/components/ui/input';
import { Table, TBody, TD, TH, THead, TR } from '@/components/ui/table';
import { show, store } from '@/routes/delivery-routes';
import type { IdName } from '@/types';

type RouteRow = {
    id: number;
    code: string;
    name: string;
    territory: string | null;
    visit_days: number[];
    stops_count: number;
    is_active: boolean;
};

export default function RoutesIndex({
    routes,
    territories,
}: {
    routes: RouteRow[];
    territories: IdName[];
}) {
    const [open, setOpen] = useState(false);
    const { data, setData, post, processing, errors } = useForm({
        code: '',
        name: '',
        territory_id: '' as number | '',
        visit_days: [1, 4] as number[],
        is_active: true,
    });

    function submit(event: FormEvent) {
        event.preventDefault();
        post(store.url());
    }

    return (
        <>
            <PageHeader
                title="Routes"
                description="Regular customer runs with set visit days. Trips are planned from routes."
                actions={
                    <Button onClick={() => setOpen(true)}>
                        <Plus />
                        New route
                    </Button>
                }
            />
            <Card>
                {routes.length === 0 ? (
                    <EmptyState icon={RouteIcon} title="No routes yet" />
                ) : (
                    <Table>
                        <THead>
                            <tr>
                                <TH>Route</TH>
                                <TH>Territory</TH>
                                <TH>Visit days</TH>
                                <TH className="text-right">Stops</TH>
                                <TH>Status</TH>
                            </tr>
                        </THead>
                        <TBody>
                            {routes.map((route) => (
                                <TR key={route.id}>
                                    <TD>
                                        <Link
                                            href={show.url(route.id)}
                                            className="font-medium text-slate-900 hover:text-primary"
                                        >
                                            {route.name}
                                        </Link>
                                        <p className="text-xs text-slate-500">
                                            {route.code}
                                        </p>
                                    </TD>
                                    <TD>{route.territory ?? '—'}</TD>
                                    <TD>
                                        <div className="flex flex-wrap gap-1">
                                            {route.visit_days.map((day) => (
                                                <Badge key={day} tone="blue">
                                                    {WEEKDAYS[day - 1]}
                                                </Badge>
                                            ))}
                                        </div>
                                    </TD>
                                    <TD className="text-right tabular-nums">
                                        {route.stops_count}
                                    </TD>
                                    <TD>
                                        <StatusBadge active={route.is_active} />
                                    </TD>
                                </TR>
                            ))}
                        </TBody>
                    </Table>
                )}
            </Card>
            <Dialog
                open={open}
                onClose={() => setOpen(false)}
                title="New route"
            >
                <form onSubmit={submit} className="grid gap-4 sm:grid-cols-2">
                    <Field label="Code" error={errors.code} required>
                        <Input
                            value={data.code}
                            onChange={(e) => setData('code', e.target.value)}
                            placeholder="RT-01"
                        />
                    </Field>
                    <Field label="Name" error={errors.name} required>
                        <Input
                            value={data.name}
                            onChange={(e) => setData('name', e.target.value)}
                            placeholder="Quezon City north loop"
                        />
                    </Field>
                    <Field
                        label="Territory"
                        error={errors.territory_id}
                        className="sm:col-span-2"
                    >
                        <Select
                            value={data.territory_id}
                            onChange={(e) =>
                                setData(
                                    'territory_id',
                                    e.target.value
                                        ? Number(e.target.value)
                                        : '',
                                )
                            }
                        >
                            <option value="">None</option>
                            {territories.map((territory) => (
                                <option key={territory.id} value={territory.id}>
                                    {territory.name}
                                </option>
                            ))}
                        </Select>
                    </Field>
                    <Field
                        label="Visit days"
                        error={errors.visit_days}
                        className="sm:col-span-2"
                    >
                        <VisitDays
                            value={data.visit_days}
                            onChange={(days) => setData('visit_days', days)}
                        />
                    </Field>
                    <div className="flex justify-end gap-2 sm:col-span-2">
                        <Button
                            variant="outline"
                            onClick={() => setOpen(false)}
                        >
                            Cancel
                        </Button>
                        <Button type="submit" disabled={processing}>
                            Create route
                        </Button>
                    </div>
                </form>
            </Dialog>
        </>
    );
}
