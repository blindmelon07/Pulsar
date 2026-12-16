import { useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { Button } from '@/components/ui/button';
import { Dialog } from '@/components/ui/dialog';
import { Field } from '@/components/ui/field';
import { Input, Select } from '@/components/ui/input';
import {
    cancel as cancelItem,
    update as updateItem,
} from '@/routes/order-items';
import { cancel as cancelOrder, merge, update } from '@/routes/orders';
import type { IdName } from '@/types';
import type { DiningOrder, OrderItem } from '@/types/dining';

const visit = { preserveScroll: true, preserveState: true } as const;

function Errors({ errors }: { errors: Record<string, string | undefined> }) {
    return Object.values(errors).map((message) => (
        <p key={message} className="text-sm text-red-600">
            {message}
        </p>
    ));
}

/** Table, guest name, guest count and service charge of the order. */
export function DetailsDialog({
    order,
    freeTables,
    onClose,
}: {
    order: DiningOrder;
    freeTables: IdName[];
    onClose: () => void;
}) {
    const { data, setData, put, processing, errors, transform } = useForm({
        dining_table_id: '',
        name: order.name ?? '',
        guests: String(order.guests ?? ''),
        service_charge_percent: String(order.service_charge_percent),
    });

    function submit(event: FormEvent) {
        event.preventDefault();
        transform(({ dining_table_id, ...rest }) =>
            dining_table_id ? { ...rest, dining_table_id } : rest,
        );
        put(update.url(order.id), { ...visit, onSuccess: onClose });
    }

    return (
        <Dialog open onClose={onClose} title="Table and details">
            <form onSubmit={submit} className="grid gap-4 sm:grid-cols-2">
                <Field
                    label="Move to table"
                    htmlFor="dining_table_id"
                    error={errors.dining_table_id}
                    className="sm:col-span-2"
                >
                    <Select
                        id="dining_table_id"
                        value={data.dining_table_id}
                        onChange={(e) =>
                            setData('dining_table_id', e.target.value)
                        }
                    >
                        <option value="">
                            {order.table_id ? 'Stay here' : 'No table'}
                        </option>
                        {freeTables.map((table) => (
                            <option key={table.id} value={table.id}>
                                {table.name}
                            </option>
                        ))}
                    </Select>
                </Field>
                <Field label="Name" htmlFor="order-name" error={errors.name}>
                    <Input
                        id="order-name"
                        value={data.name}
                        onChange={(e) => setData('name', e.target.value)}
                    />
                </Field>
                <Field
                    label="Guests"
                    htmlFor="order-guests"
                    error={errors.guests}
                >
                    <Input
                        id="order-guests"
                        type="number"
                        min="1"
                        value={data.guests}
                        onChange={(e) => setData('guests', e.target.value)}
                    />
                </Field>
                <Field
                    label="Service charge (%)"
                    htmlFor="order-service"
                    error={errors.service_charge_percent}
                >
                    <Input
                        id="order-service"
                        type="number"
                        min="0"
                        max="100"
                        step="0.01"
                        value={data.service_charge_percent}
                        onChange={(e) =>
                            setData('service_charge_percent', e.target.value)
                        }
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

export function MergeDialog({
    order,
    otherOrders,
    onClose,
}: {
    order: DiningOrder;
    otherOrders: IdName[];
    onClose: () => void;
}) {
    const { data, setData, post, processing, errors } = useForm({
        target_id: otherOrders[0]?.id ?? '',
    });

    function submit(event: FormEvent) {
        event.preventDefault();
        post(merge.url(order.id), { onSuccess: onClose });
    }

    return (
        <Dialog
            open
            onClose={onClose}
            title="Merge into another order"
            description="All unpaid items move over and this order closes."
        >
            <form onSubmit={submit} className="flex flex-col gap-4">
                <Field label="Merge into" htmlFor="target_id">
                    <Select
                        id="target_id"
                        value={data.target_id}
                        onChange={(e) =>
                            setData('target_id', Number(e.target.value))
                        }
                    >
                        {otherOrders.map((other) => (
                            <option key={other.id} value={other.id}>
                                {other.name}
                            </option>
                        ))}
                    </Select>
                </Field>
                <Errors errors={errors} />
                <div className="flex justify-end gap-2">
                    <Button variant="outline" onClick={onClose}>
                        Cancel
                    </Button>
                    <Button type="submit" disabled={processing}>
                        Merge
                    </Button>
                </div>
            </form>
        </Dialog>
    );
}

/** Cancels one sent item, or the whole order when no item is given. */
export function CancelDialog({
    order,
    item,
    onClose,
}: {
    order: DiningOrder;
    item: OrderItem | null;
    onClose: () => void;
}) {
    const { data, setData, post, processing, errors } = useForm({ reason: '' });

    function submit(event: FormEvent) {
        event.preventDefault();
        post(item ? cancelItem.url(item.id) : cancelOrder.url(order.id), {
            ...visit,
            onSuccess: onClose,
        });
    }

    return (
        <Dialog
            open
            onClose={onClose}
            title={`Cancel ${item ? item.name : 'this order'}?`}
            description="Items already being prepared need a manager."
        >
            <form onSubmit={submit} className="flex flex-col gap-4">
                <Field label="Reason" htmlFor="reason">
                    <Input
                        id="reason"
                        autoFocus
                        maxLength={255}
                        placeholder="Wrong item, guest changed their mind"
                        value={data.reason}
                        onChange={(e) => setData('reason', e.target.value)}
                    />
                </Field>
                <Errors errors={errors} />
                <div className="flex justify-end gap-2">
                    <Button variant="outline" onClick={onClose}>
                        Keep it
                    </Button>
                    <Button
                        type="submit"
                        variant="danger"
                        disabled={processing}
                    >
                        Cancel {item ? 'item' : 'order'}
                    </Button>
                </div>
            </form>
        </Dialog>
    );
}

export function NoteDialog({
    item,
    onClose,
}: {
    item: OrderItem;
    onClose: () => void;
}) {
    const { data, setData, put, processing, errors } = useForm({
        notes: item.notes ?? '',
    });

    function submit(event: FormEvent) {
        event.preventDefault();
        put(updateItem.url(item.id), { ...visit, onSuccess: onClose });
    }

    return (
        <Dialog open onClose={onClose} title={`Note for ${item.name}`}>
            <form onSubmit={submit} className="flex flex-col gap-4">
                <Input
                    aria-label="Note"
                    autoFocus
                    maxLength={200}
                    placeholder="No onions, extra ice"
                    value={data.notes}
                    onChange={(e) => setData('notes', e.target.value)}
                />
                <Errors errors={errors} />
                <Button
                    type="submit"
                    disabled={processing}
                    className="self-end"
                >
                    Save note
                </Button>
            </form>
        </Dialog>
    );
}
