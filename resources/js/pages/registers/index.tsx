import { Link, useForm } from '@inertiajs/react';
import { Monitor, Pencil, Plus } from 'lucide-react';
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
import { formatDateTime } from '@/lib/format';
import { show as showSession } from '@/routes/register-sessions';
import { store, update } from '@/routes/registers';
import type { IdName } from '@/types';

type RegisterRow = {
    id: number;
    code: string;
    name: string;
    warehouse_id: number;
    warehouse: string;
    is_active: boolean;
    open_session: { id: number; cashier: string; opened_at: string } | null;
};

function RegisterDialog({
    register,
    warehouses,
    open,
    onClose,
}: {
    register: RegisterRow | null;
    warehouses: IdName[];
    open: boolean;
    onClose: () => void;
}) {
    const { data, setData, post, put, processing, errors } = useForm({
        code: register?.code ?? '',
        name: register?.name ?? '',
        warehouse_id: register?.warehouse_id ?? warehouses[0]?.id ?? '',
        is_active: register?.is_active ?? true,
    });

    function submit(event: FormEvent) {
        event.preventDefault();
        const options = { preserveScroll: true, onSuccess: onClose };

        if (register) {
            put(update.url(register.id), options);
        } else {
            post(store.url(), options);
        }
    }

    return (
        <Dialog
            open={open}
            onClose={onClose}
            title={register ? 'Edit register' : 'New register'}
        >
            <form onSubmit={submit} className="grid gap-4 sm:grid-cols-2">
                <Field label="Code" htmlFor="code" error={errors.code} required>
                    <Input
                        id="code"
                        placeholder="REG-01"
                        value={data.code}
                        onChange={(e) => setData('code', e.target.value)}
                    />
                </Field>
                <Field label="Name" htmlFor="name" error={errors.name} required>
                    <Input
                        id="name"
                        placeholder="Counter 1"
                        value={data.name}
                        onChange={(e) => setData('name', e.target.value)}
                    />
                </Field>
                <Field
                    label="Sells from warehouse"
                    htmlFor="warehouse_id"
                    error={errors.warehouse_id}
                    hint="Stock for sales on this register comes from here."
                    className="sm:col-span-2"
                    required
                >
                    <Select
                        id="warehouse_id"
                        value={data.warehouse_id}
                        onChange={(e) =>
                            setData('warehouse_id', Number(e.target.value))
                        }
                    >
                        {warehouses.map((warehouse) => (
                            <option key={warehouse.id} value={warehouse.id}>
                                {warehouse.name}
                            </option>
                        ))}
                    </Select>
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

export default function RegistersIndex({
    registers,
    warehouses,
}: {
    registers: RegisterRow[];
    warehouses: IdName[];
}) {
    const [editing, setEditing] = useState<RegisterRow | null>(null);
    const [open, setOpen] = useState(false);
    const [dialogKey, setDialogKey] = useState(0);

    function openDialog(register: RegisterRow | null) {
        setEditing(register);
        setDialogKey((key) => key + 1);
        setOpen(true);
    }

    return (
        <>
            <PageHeader
                title="Registers"
                description="POS terminals and the warehouse each one sells from."
                actions={
                    <Button onClick={() => openDialog(null)}>
                        <Plus />
                        New register
                    </Button>
                }
            />
            <Card>
                {registers.length === 0 ? (
                    <EmptyState icon={Monitor} title="No registers yet" />
                ) : (
                    <Table>
                        <THead>
                            <tr>
                                <TH>Register</TH>
                                <TH>Warehouse</TH>
                                <TH>Current session</TH>
                                <TH>Status</TH>
                                <TH className="w-16" />
                            </tr>
                        </THead>
                        <TBody>
                            {registers.map((register) => (
                                <TR key={register.id}>
                                    <TD>
                                        <span className="font-medium text-slate-900">
                                            {register.name}
                                        </span>
                                        <p className="text-xs text-slate-500">
                                            {register.code}
                                        </p>
                                    </TD>
                                    <TD>{register.warehouse}</TD>
                                    <TD>
                                        {register.open_session ? (
                                            <Link
                                                href={showSession.url(
                                                    register.open_session.id,
                                                )}
                                                className="hover:text-primary"
                                            >
                                                <Badge tone="green">Open</Badge>{' '}
                                                {register.open_session.cashier}{' '}
                                                since{' '}
                                                {formatDateTime(
                                                    register.open_session
                                                        .opened_at,
                                                )}
                                            </Link>
                                        ) : (
                                            <span className="text-slate-400">
                                                Closed
                                            </span>
                                        )}
                                    </TD>
                                    <TD>
                                        <StatusBadge
                                            active={register.is_active}
                                        />
                                    </TD>
                                    <TD>
                                        <Button
                                            variant="ghost"
                                            size="icon"
                                            aria-label="Edit"
                                            onClick={() => openDialog(register)}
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
            <RegisterDialog
                key={dialogKey}
                register={editing}
                warehouses={warehouses}
                open={open}
                onClose={() => setOpen(false)}
            />
        </>
    );
}
