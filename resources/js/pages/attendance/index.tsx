import { router, useForm } from '@inertiajs/react';
import { ChevronLeft, ChevronRight, MapPin, Pencil, Users } from 'lucide-react';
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
import { Input } from '@/components/ui/input';
import { Table, TBody, TD, TH, THead, TR } from '@/components/ui/table';
import { destroy, index, store } from '@/routes/attendance';

type AttendanceRow = {
    employee_id: number;
    code: string;
    name: string;
    shift: string;
    is_rest_day: boolean;
    leave: string | null;
    record: {
        id: number;
        time_in: string | null;
        time_out: string | null;
        minutes_worked: number;
        minutes_late: number;
        minutes_undertime: number;
        overtime_minutes: number;
        source: string;
        has_location: boolean;
        latitude_in: string | null;
        longitude_in: string | null;
        notes: string | null;
    } | null;
};

function hours(minutes: number): string {
    return `${Math.floor(minutes / 60)}h ${String(minutes % 60).padStart(2, '0')}m`;
}

function shiftDate(date: string, days: number): string {
    const value = new Date(`${date}T00:00:00`);
    value.setDate(value.getDate() + days);

    return [
        value.getFullYear(),
        String(value.getMonth() + 1).padStart(2, '0'),
        String(value.getDate()).padStart(2, '0'),
    ].join('-');
}

function EntryDialog({
    row,
    date,
    open,
    onClose,
}: {
    row: AttendanceRow | null;
    date: string;
    open: boolean;
    onClose: () => void;
}) {
    const { data, setData, post, processing, errors } = useForm({
        employee_id: row?.employee_id ?? 0,
        work_date: date,
        time_in: row?.record?.time_in ?? '',
        time_out: row?.record?.time_out ?? '',
        overtime_minutes: String(row?.record?.overtime_minutes ?? 0),
        notes: row?.record?.notes ?? '',
    });

    function submit(event: FormEvent) {
        event.preventDefault();
        post(store.url(), { preserveScroll: true, onSuccess: onClose });
    }

    return (
        <Dialog
            open={open}
            onClose={onClose}
            title={row ? `${row.name} · ${date}` : 'Attendance'}
            description={row ? `Shift ${row.shift}` : undefined}
        >
            <form onSubmit={submit} className="grid gap-4 sm:grid-cols-2">
                <Field label="Time in" error={errors.time_in}>
                    <Input
                        type="time"
                        value={data.time_in}
                        onChange={(e) => setData('time_in', e.target.value)}
                    />
                </Field>
                <Field label="Time out" error={errors.time_out}>
                    <Input
                        type="time"
                        value={data.time_out}
                        onChange={(e) => setData('time_out', e.target.value)}
                    />
                </Field>
                <Field
                    label="Approved overtime (minutes)"
                    error={errors.overtime_minutes}
                    hint="Only approved overtime is paid."
                >
                    <Input
                        type="number"
                        min="0"
                        step="15"
                        value={data.overtime_minutes}
                        onChange={(e) =>
                            setData('overtime_minutes', e.target.value)
                        }
                    />
                </Field>
                <Field label="Notes" error={errors.notes}>
                    <Input
                        value={data.notes}
                        onChange={(e) => setData('notes', e.target.value)}
                    />
                </Field>
                {errors.work_date && (
                    <p className="text-sm text-red-600 sm:col-span-2">
                        {errors.work_date}
                    </p>
                )}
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

export default function AttendanceIndex({
    date,
    holiday,
    rows,
}: {
    date: string;
    holiday: { name: string; type: string } | null;
    rows: AttendanceRow[];
}) {
    const [editing, setEditing] = useState<AttendanceRow | null>(null);
    const [open, setOpen] = useState(false);
    const [key, setKey] = useState(0);

    function go(next: string) {
        router.get(index.url(), { date: next }, { preserveScroll: true });
    }

    function edit(row: AttendanceRow) {
        setEditing(row);
        setKey((value) => value + 1);
        setOpen(true);
    }

    const present = rows.filter((row) => row.record?.time_in).length;
    const late = rows.filter(
        (row) => (row.record?.minutes_late ?? 0) > 0,
    ).length;
    const weekday = new Date(`${date}T00:00:00`).toLocaleDateString('en-PH', {
        weekday: 'long',
        month: 'long',
        day: 'numeric',
        year: 'numeric',
    });

    return (
        <>
            <PageHeader
                title="Attendance"
                description={`${weekday} · ${present} of ${rows.length} present · ${late} late`}
                actions={
                    <div className="flex items-center gap-2">
                        <Button
                            variant="outline"
                            size="icon"
                            aria-label="Previous day"
                            onClick={() => go(shiftDate(date, -1))}
                        >
                            <ChevronLeft />
                        </Button>
                        <Input
                            type="date"
                            className="w-40"
                            value={date}
                            onChange={(e) =>
                                e.target.value && go(e.target.value)
                            }
                        />
                        <Button
                            variant="outline"
                            size="icon"
                            aria-label="Next day"
                            onClick={() => go(shiftDate(date, 1))}
                        >
                            <ChevronRight />
                        </Button>
                    </div>
                }
            />
            {holiday && (
                <Card className="mb-4 border-violet-200 bg-violet-50/60 px-4 py-3 text-sm text-violet-900">
                    {holiday.name} · {holiday.type}
                </Card>
            )}
            <Card>
                {rows.length === 0 ? (
                    <EmptyState
                        icon={Users}
                        title="No employees on the payroll this day"
                    />
                ) : (
                    <Table>
                        <THead>
                            <tr>
                                <TH>Employee</TH>
                                <TH>In</TH>
                                <TH>Out</TH>
                                <TH className="text-right">Worked</TH>
                                <TH className="text-right">Late</TH>
                                <TH className="text-right">Undertime</TH>
                                <TH className="text-right">OT</TH>
                                <TH>Notes</TH>
                                <TH className="w-24" />
                            </tr>
                        </THead>
                        <TBody>
                            {rows.map((row) => {
                                const record = row.record;

                                return (
                                    <TR key={row.employee_id}>
                                        <TD>
                                            <span className="font-medium text-slate-900">
                                                {row.name}
                                            </span>
                                            <p className="text-xs text-slate-500">
                                                {row.code} · {row.shift}
                                            </p>
                                        </TD>
                                        {record?.time_in ? (
                                            <>
                                                <TD className="tabular-nums">
                                                    <span className="inline-flex items-center gap-1">
                                                        {record.time_in}
                                                        {record.has_location && (
                                                            <a
                                                                href={`https://www.openstreetmap.org/?mlat=${record.latitude_in}&mlon=${record.longitude_in}#map=18/${record.latitude_in}/${record.longitude_in}`}
                                                                target="_blank"
                                                                rel="noreferrer"
                                                                aria-label="Clock-in location"
                                                                className="text-slate-400 hover:text-primary"
                                                            >
                                                                <MapPin className="size-3.5" />
                                                            </a>
                                                        )}
                                                    </span>
                                                </TD>
                                                <TD className="tabular-nums">
                                                    {record.time_out ?? (
                                                        <Badge tone="blue">
                                                            On shift
                                                        </Badge>
                                                    )}
                                                </TD>
                                                <TD className="text-right tabular-nums">
                                                    {record.minutes_worked
                                                        ? hours(
                                                              record.minutes_worked,
                                                          )
                                                        : '—'}
                                                </TD>
                                                <TD className="text-right tabular-nums">
                                                    {record.minutes_late > 0 ? (
                                                        <span className="text-amber-700">
                                                            {
                                                                record.minutes_late
                                                            }
                                                            m
                                                        </span>
                                                    ) : (
                                                        '—'
                                                    )}
                                                </TD>
                                                <TD className="text-right tabular-nums">
                                                    {record.minutes_undertime >
                                                    0
                                                        ? `${record.minutes_undertime}m`
                                                        : '—'}
                                                </TD>
                                                <TD className="text-right tabular-nums">
                                                    {record.overtime_minutes > 0
                                                        ? hours(
                                                              record.overtime_minutes,
                                                          )
                                                        : '—'}
                                                </TD>
                                            </>
                                        ) : (
                                            <TD colSpan={6}>
                                                {row.leave ? (
                                                    <Badge tone="violet">
                                                        {row.leave}
                                                    </Badge>
                                                ) : row.is_rest_day ? (
                                                    <Badge>Rest day</Badge>
                                                ) : holiday ? (
                                                    <Badge tone="violet">
                                                        Holiday
                                                    </Badge>
                                                ) : (
                                                    <Badge tone="red">
                                                        No time in
                                                    </Badge>
                                                )}
                                            </TD>
                                        )}
                                        <TD className="max-w-48 truncate text-slate-500">
                                            {record?.notes}
                                            {record && (
                                                <p className="text-xs text-slate-400">
                                                    {record.source}
                                                </p>
                                            )}
                                        </TD>
                                        <TD>
                                            <div className="flex justify-end">
                                                <Button
                                                    variant="ghost"
                                                    size="icon"
                                                    aria-label="Edit attendance"
                                                    onClick={() => edit(row)}
                                                >
                                                    <Pencil />
                                                </Button>
                                                {record && (
                                                    <ConfirmDelete
                                                        iconOnly
                                                        url={destroy.url(
                                                            record.id,
                                                        )}
                                                        title="Remove attendance"
                                                        message={`Remove ${row.name}'s attendance for ${date}? The day will count as an absence unless it is a rest day, holiday or leave.`}
                                                        label="Remove"
                                                    />
                                                )}
                                            </div>
                                        </TD>
                                    </TR>
                                );
                            })}
                        </TBody>
                    </Table>
                )}
            </Card>
            <EntryDialog
                key={key}
                row={editing}
                date={date}
                open={open}
                onClose={() => setOpen(false)}
            />
        </>
    );
}
