import { useForm } from '@inertiajs/react';
import { Pencil, Plus, Ruler } from 'lucide-react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import { ConfirmDelete } from '@/components/confirm-delete';
import { EmptyState } from '@/components/empty-state';
import { PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Dialog } from '@/components/ui/dialog';
import { Field } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { Table, TBody, TD, TH, THead, TR } from '@/components/ui/table';
import { destroy, store, update } from '@/routes/units';

type UnitRow = {
    id: number;
    name: string;
    abbreviation: string;
    products_count: number;
    product_units_count: number;
};

function UnitDialog({
    unit,
    open,
    onClose,
}: {
    unit: UnitRow | null;
    open: boolean;
    onClose: () => void;
}) {
    const { data, setData, post, put, processing, errors } = useForm({
        name: unit?.name ?? '',
        abbreviation: unit?.abbreviation ?? '',
    });

    function submit(event: FormEvent) {
        event.preventDefault();
        const options = { preserveScroll: true, onSuccess: onClose };

        if (unit) {
            put(update.url(unit.id), options);
        } else {
            post(store.url(), options);
        }
    }

    return (
        <Dialog
            open={open}
            onClose={onClose}
            title={unit ? 'Edit unit' : 'New unit'}
        >
            <form onSubmit={submit} className="flex flex-col gap-4">
                <Field label="Name" htmlFor="name" error={errors.name} required>
                    <Input
                        id="name"
                        autoFocus
                        placeholder="Piece"
                        value={data.name}
                        onChange={(e) => setData('name', e.target.value)}
                    />
                </Field>
                <Field
                    label="Abbreviation"
                    htmlFor="abbreviation"
                    error={errors.abbreviation}
                    required
                >
                    <Input
                        id="abbreviation"
                        placeholder="pc"
                        value={data.abbreviation}
                        onChange={(e) =>
                            setData('abbreviation', e.target.value)
                        }
                    />
                </Field>
                <div className="flex justify-end gap-2">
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

export default function UnitsIndex({ units }: { units: UnitRow[] }) {
    const [editing, setEditing] = useState<UnitRow | null>(null);
    const [open, setOpen] = useState(false);
    const [dialogKey, setDialogKey] = useState(0);

    function openDialog(unit: UnitRow | null) {
        setEditing(unit);
        setDialogKey((key) => key + 1);
        setOpen(true);
    }

    return (
        <>
            <PageHeader
                title="Units of measure"
                description="Base units for stock and alternate units for selling."
                actions={
                    <Button onClick={() => openDialog(null)}>
                        <Plus />
                        New unit
                    </Button>
                }
            />

            <Card>
                {units.length === 0 ? (
                    <EmptyState icon={Ruler} title="No units yet" />
                ) : (
                    <Table>
                        <THead>
                            <tr>
                                <TH>Name</TH>
                                <TH>Abbreviation</TH>
                                <TH className="text-right">Used by</TH>
                                <TH className="w-24" />
                            </tr>
                        </THead>
                        <TBody>
                            {units.map((unit) => (
                                <TR key={unit.id}>
                                    <TD className="font-medium text-slate-900">
                                        {unit.name}
                                    </TD>
                                    <TD>{unit.abbreviation}</TD>
                                    <TD className="text-right tabular-nums">
                                        {unit.products_count +
                                            unit.product_units_count}{' '}
                                        products
                                    </TD>
                                    <TD>
                                        <div className="flex justify-end">
                                            <Button
                                                variant="ghost"
                                                size="icon"
                                                aria-label="Edit"
                                                onClick={() => openDialog(unit)}
                                            >
                                                <Pencil />
                                            </Button>
                                            <ConfirmDelete
                                                iconOnly
                                                url={destroy.url(unit.id)}
                                                title={`Delete ${unit.name}?`}
                                                message="Units that are in use by products cannot be deleted."
                                            />
                                        </div>
                                    </TD>
                                </TR>
                            ))}
                        </TBody>
                    </Table>
                )}
            </Card>

            <UnitDialog
                key={dialogKey}
                unit={editing}
                open={open}
                onClose={() => setOpen(false)}
            />
        </>
    );
}
