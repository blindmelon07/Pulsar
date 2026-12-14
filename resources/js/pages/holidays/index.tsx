import { router, useForm } from '@inertiajs/react';
import {
    CalendarDays,
    ChevronLeft,
    ChevronRight,
    Pencil,
    Plus,
} from 'lucide-react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import { ConfirmDelete } from '@/components/confirm-delete';
import { EmptyState } from '@/components/empty-state';
import { PageHeader } from '@/components/page-header';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Dialog } from '@/components/ui/dialog';
import { Field } from '@/components/ui/field';
import { Input, Select } from '@/components/ui/input';
import { Table, TBody, TD, TH, THead, TR } from '@/components/ui/table';
import { destroy, index, store, update } from '@/routes/holidays';
import type { Option } from '@/types';

type HolidayRow = {
    id: number;
    date: string;
    name: string;
    type: string;
    type_label: string;
};

function HolidayDialog({
    holiday,
    year,
    types,
    open,
    onClose,
}: {
    holiday: HolidayRow | null;
    year: number;
    types: Option[];
    open: boolean;
    onClose: () => void;
}) {
    const { data, setData, post, put, processing, errors } = useForm({
        date: holiday?.date ?? `${year}-01-01`,
        name: holiday?.name ?? '',
        type: holiday?.type ?? 'regular',
    });

    function submit(event: FormEvent) {
        event.preventDefault();
        const options = { preserveScroll: true, onSuccess: onClose };

        if (holiday) {
            put(update.url(holiday.id), options);
        } else {
            post(store.url(), options);
        }
    }

    return (
        <Dialog
            open={open}
            onClose={onClose}
            title={holiday ? 'Edit holiday' : 'New holiday'}
            description="Regular holidays: 200% if worked, paid even if not worked. Special days: 130% if worked, no work no pay."
        >
            <form onSubmit={submit} className="grid gap-4 sm:grid-cols-2">
                <Field label="Date" error={errors.date} required>
                    <Input
                        type="date"
                        value={data.date}
                        onChange={(e) => setData('date', e.target.value)}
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
                <Field
                    label="Name"
                    error={errors.name}
                    required
                    className="sm:col-span-2"
                >
                    <Input
                        value={data.name}
                        onChange={(e) => setData('name', e.target.value)}
                        placeholder="Rizal Day"
                    />
                </Field>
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

export default function HolidaysIndex({
    year,
    holidays,
    types,
}: {
    year: number;
    holidays: HolidayRow[];
    types: Option[];
}) {
    const [editing, setEditing] = useState<HolidayRow | null>(null);
    const [open, setOpen] = useState(false);
    const [key, setKey] = useState(0);

    function openDialog(holiday: HolidayRow | null) {
        setEditing(holiday);
        setKey((value) => value + 1);
        setOpen(true);
    }

    const goToYear = (next: number) =>
        router.get(index.url(), { year: next }, { preserveScroll: true });

    return (
        <>
            <PageHeader
                title={`Holidays ${year}`}
                description="Proclaimed holidays for holiday pay. Add each year's list when it is announced."
                actions={
                    <>
                        <Button
                            variant="outline"
                            size="icon"
                            aria-label="Previous year"
                            onClick={() => goToYear(year - 1)}
                        >
                            <ChevronLeft />
                        </Button>
                        <Button
                            variant="outline"
                            size="icon"
                            aria-label="Next year"
                            onClick={() => goToYear(year + 1)}
                        >
                            <ChevronRight />
                        </Button>
                        <Button onClick={() => openDialog(null)}>
                            <Plus />
                            New holiday
                        </Button>
                    </>
                }
            />
            <Card>
                {holidays.length === 0 ? (
                    <EmptyState
                        icon={CalendarDays}
                        title={`No holidays set for ${year}`}
                    />
                ) : (
                    <Table>
                        <THead>
                            <tr>
                                <TH>Date</TH>
                                <TH>Holiday</TH>
                                <TH>Type</TH>
                                <TH className="w-24" />
                            </tr>
                        </THead>
                        <TBody>
                            {holidays.map((holiday) => (
                                <TR key={holiday.id}>
                                    <TD className="whitespace-nowrap tabular-nums">
                                        {new Date(
                                            `${holiday.date}T00:00:00`,
                                        ).toLocaleDateString('en-PH', {
                                            weekday: 'short',
                                            month: 'short',
                                            day: 'numeric',
                                        })}
                                    </TD>
                                    <TD className="font-medium text-slate-900">
                                        {holiday.name}
                                    </TD>
                                    <TD>
                                        <Badge
                                            tone={
                                                holiday.type === 'regular'
                                                    ? 'violet'
                                                    : 'blue'
                                            }
                                        >
                                            {holiday.type_label}
                                        </Badge>
                                    </TD>
                                    <TD>
                                        <div className="flex justify-end">
                                            <Button
                                                variant="ghost"
                                                size="icon"
                                                aria-label="Edit"
                                                onClick={() =>
                                                    openDialog(holiday)
                                                }
                                            >
                                                <Pencil />
                                            </Button>
                                            <ConfirmDelete
                                                iconOnly
                                                url={destroy.url(holiday.id)}
                                                title="Remove holiday"
                                                message={`Remove ${holiday.name}? Draft payrolls covering it need to be regenerated.`}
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
            <HolidayDialog
                key={key}
                holiday={editing}
                year={year}
                types={types}
                open={open}
                onClose={() => setOpen(false)}
            />
        </>
    );
}
