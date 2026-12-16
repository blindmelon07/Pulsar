import { useForm } from '@inertiajs/react';
import { Armchair, Pencil, Plus } from 'lucide-react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import { ConfirmDelete } from '@/components/confirm-delete';
import { EmptyState } from '@/components/empty-state';
import { PageHeader } from '@/components/page-header';
import { StatusBadge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Dialog } from '@/components/ui/dialog';
import { Field } from '@/components/ui/field';
import { Checkbox, Input } from '@/components/ui/input';
import { Table, TBody, TD, TH, THead, TR } from '@/components/ui/table';
import { destroy, store, update } from '@/routes/dining-tables';

type DiningTable = {
    id: number;
    name: string;
    area: string | null;
    seats: number;
    is_active: boolean;
};

function TableDialog({
    table,
    areas,
    open,
    onClose,
}: {
    table: DiningTable | null;
    areas: string[];
    open: boolean;
    onClose: () => void;
}) {
    const { data, setData, post, put, processing, errors } = useForm({
        name: table?.name ?? '',
        area: table?.area ?? '',
        seats: String(table?.seats ?? 4),
        is_active: table?.is_active ?? true,
    });

    function submit(event: FormEvent) {
        event.preventDefault();
        const options = { preserveScroll: true, onSuccess: onClose };

        if (table) {
            put(update.url(table.id), options);
        } else {
            post(store.url(), options);
        }
    }

    return (
        <Dialog
            open={open}
            onClose={onClose}
            title={table ? 'Edit table' : 'New table'}
        >
            <form onSubmit={submit} className="grid gap-4 sm:grid-cols-2">
                <Field
                    label="Name"
                    htmlFor="name"
                    error={errors.name}
                    className="sm:col-span-2"
                    required
                >
                    <Input
                        id="name"
                        placeholder="Table 1"
                        autoFocus
                        value={data.name}
                        onChange={(e) => setData('name', e.target.value)}
                    />
                </Field>
                <Field
                    label="Area"
                    htmlFor="area"
                    error={errors.area}
                    hint="Tables are grouped by area."
                >
                    <Input
                        id="area"
                        list="areas"
                        placeholder="Main hall, Terrace, Bar"
                        value={data.area}
                        onChange={(e) => setData('area', e.target.value)}
                    />
                    <datalist id="areas">
                        {areas.map((area) => (
                            <option key={area} value={area} />
                        ))}
                    </datalist>
                </Field>
                <Field
                    label="Seats"
                    htmlFor="seats"
                    error={errors.seats}
                    required
                >
                    <Input
                        id="seats"
                        type="number"
                        min="1"
                        value={data.seats}
                        onChange={(e) => setData('seats', e.target.value)}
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

export default function DiningTablesIndex({
    tables,
}: {
    tables: DiningTable[];
}) {
    const [editing, setEditing] = useState<DiningTable | null>(null);
    const [open, setOpen] = useState(false);
    const [dialogKey, setDialogKey] = useState(0);
    const areas = [
        ...new Set(tables.map((table) => table.area).filter((area) => !!area)),
    ] as string[];

    function openDialog(table: DiningTable | null) {
        setEditing(table);
        setDialogKey((key) => key + 1);
        setOpen(true);
    }

    const newTable = (
        <Button onClick={() => openDialog(null)}>
            <Plus />
            New table
        </Button>
    );

    return (
        <>
            <PageHeader
                title="Table setup"
                description="Tables and bar seats your staff can open orders on."
                actions={newTable}
            />
            <Card>
                {tables.length === 0 ? (
                    <EmptyState
                        icon={Armchair}
                        title="No tables yet"
                        description="Add your tables to start taking dine-in orders. Tabs and takeout work without them."
                    />
                ) : (
                    <Table>
                        <THead>
                            <tr>
                                <TH>Table</TH>
                                <TH>Area</TH>
                                <TH>Seats</TH>
                                <TH>Status</TH>
                                <TH className="w-24" />
                            </tr>
                        </THead>
                        <TBody>
                            {tables.map((table) => (
                                <TR key={table.id}>
                                    <TD className="font-medium text-slate-900">
                                        {table.name}
                                    </TD>
                                    <TD>{table.area ?? '—'}</TD>
                                    <TD>{table.seats}</TD>
                                    <TD>
                                        <StatusBadge active={table.is_active} />
                                    </TD>
                                    <TD className="flex justify-end gap-1">
                                        <Button
                                            variant="ghost"
                                            size="icon"
                                            aria-label={`Edit ${table.name}`}
                                            onClick={() => openDialog(table)}
                                        >
                                            <Pencil />
                                        </Button>
                                        <ConfirmDelete
                                            iconOnly
                                            url={destroy.url(table.id)}
                                            title={`Delete ${table.name}?`}
                                            message="Tables with past orders cannot be deleted; mark them inactive instead."
                                        />
                                    </TD>
                                </TR>
                            ))}
                        </TBody>
                    </Table>
                )}
            </Card>
            <TableDialog
                key={dialogKey}
                table={editing}
                areas={areas}
                open={open}
                onClose={() => setOpen(false)}
            />
        </>
    );
}
