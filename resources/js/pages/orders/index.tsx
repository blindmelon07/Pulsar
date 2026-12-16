import { Link, useForm, usePoll } from '@inertiajs/react';
import { Beer, ShoppingBag, Users, Utensils } from 'lucide-react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import { EmptyState } from '@/components/empty-state';
import { PageHeader } from '@/components/page-header';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Dialog } from '@/components/ui/dialog';
import { Field } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { elapsed, formatMoney } from '@/lib/format';
import { show, store } from '@/routes/orders';

type OrderSummary = {
    id: number;
    number: string;
    title: string;
    name: string | null;
    type: string;
    guests: number | null;
    server: string;
    opened_at: string;
    total: string;
    unsent: number;
    ready: number;
};

type FloorTable = {
    id: number;
    name: string;
    area: string | null;
    seats: number;
    order: OrderSummary | null;
};

type NewOrder = {
    type: 'dine_in' | 'tab' | 'takeout';
    table: FloorTable | null;
};

const dialogTitles: Record<NewOrder['type'], string> = {
    dine_in: 'Open table',
    tab: 'New bar tab',
    takeout: 'New takeout order',
};

function OrderDetails({ order }: { order: OrderSummary }) {
    return (
        <>
            <p className="text-lg font-semibold text-slate-900 tabular-nums">
                {formatMoney(order.total)}
            </p>
            <p className="text-xs text-slate-600">
                {elapsed(order.opened_at)} · {order.server}
                {order.guests ? ` · ${order.guests} guests` : ''}
            </p>
            <div className="mt-auto flex flex-wrap gap-1 pt-2">
                {order.ready > 0 && (
                    <Badge tone="green">{order.ready} ready</Badge>
                )}
                {order.unsent > 0 && (
                    <Badge tone="amber">{order.unsent} not sent</Badge>
                )}
            </div>
        </>
    );
}

function OpenOrderDialog({
    target,
    onClose,
}: {
    target: NewOrder;
    onClose: () => void;
}) {
    const { data, setData, post, processing, errors } = useForm({
        type: target.type,
        dining_table_id: target.table?.id ?? null,
        name: '',
        guests: '',
    });

    function submit(event: FormEvent) {
        event.preventDefault();
        post(store.url());
    }

    return (
        <Dialog
            open
            onClose={onClose}
            title={
                target.table
                    ? `Open ${target.table.name}`
                    : dialogTitles[target.type]
            }
        >
            <form onSubmit={submit} className="flex flex-col gap-4">
                {target.type === 'dine_in' && (
                    <Field
                        label="Guests"
                        htmlFor="guests"
                        error={errors.guests ?? errors.dining_table_id}
                    >
                        <Input
                            id="guests"
                            type="number"
                            min="1"
                            autoFocus
                            placeholder={`Seats ${target.table?.seats}`}
                            value={data.guests}
                            onChange={(e) => setData('guests', e.target.value)}
                        />
                    </Field>
                )}
                <Field
                    label={target.type === 'tab' ? 'Tab name' : 'Guest name'}
                    htmlFor="name"
                    error={errors.name}
                    required={target.type === 'tab'}
                >
                    <Input
                        id="name"
                        autoFocus={target.type !== 'dine_in'}
                        placeholder={
                            target.type === 'tab' ? undefined : 'Optional'
                        }
                        value={data.name}
                        onChange={(e) => setData('name', e.target.value)}
                    />
                </Field>
                <div className="flex justify-end gap-2">
                    <Button variant="outline" onClick={onClose}>
                        Cancel
                    </Button>
                    <Button type="submit" disabled={processing}>
                        Start order
                    </Button>
                </div>
            </form>
        </Dialog>
    );
}

export default function OrdersIndex({
    tables,
    others,
}: {
    tables: FloorTable[];
    others: OrderSummary[];
}) {
    const [opening, setOpening] = useState<NewOrder | null>(null);
    usePoll(10_000, { only: ['tables', 'others'] });

    const areas = [...new Set(tables.map((table) => table.area ?? 'Tables'))];
    const tile =
        'flex min-h-32 flex-col rounded-xl border p-3 text-left transition-colors focus-visible:ring-2 focus-visible:ring-primary/40 focus-visible:outline-none';

    return (
        <>
            <PageHeader
                title="Tables & orders"
                actions={
                    <>
                        <Button
                            variant="outline"
                            onClick={() =>
                                setOpening({ type: 'takeout', table: null })
                            }
                        >
                            <ShoppingBag />
                            Takeout
                        </Button>
                        <Button
                            variant="outline"
                            onClick={() =>
                                setOpening({ type: 'tab', table: null })
                            }
                        >
                            <Beer />
                            Bar tab
                        </Button>
                    </>
                }
            />
            <div className="flex flex-col gap-8">
                {others.length > 0 && (
                    <section>
                        <h2 className="mb-3 font-semibold text-slate-900">
                            Tabs and takeout
                        </h2>
                        <div className="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-5">
                            {others.map((order) => (
                                <Link
                                    key={order.id}
                                    href={show.url(order.id)}
                                    className={`${tile} border-primary/40 bg-primary-soft hover:border-primary`}
                                >
                                    <p className="truncate font-medium text-slate-900">
                                        {order.name ?? order.number}
                                    </p>
                                    <p className="text-xs text-slate-600">
                                        {order.type}
                                    </p>
                                    <OrderDetails order={order} />
                                </Link>
                            ))}
                        </div>
                    </section>
                )}
                {tables.length === 0 && (
                    <Card>
                        <EmptyState
                            icon={Utensils}
                            title="No tables yet"
                            description="A manager can add them under Table setup. Bar tabs and takeout work without tables."
                        />
                    </Card>
                )}
                {areas.map((area) => (
                    <section key={area}>
                        <h2 className="mb-3 font-semibold text-slate-900">
                            {area}
                        </h2>
                        <div className="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-5">
                            {tables
                                .filter(
                                    (table) =>
                                        (table.area ?? 'Tables') === area,
                                )
                                .map((table) =>
                                    table.order ? (
                                        <Link
                                            key={table.id}
                                            href={show.url(table.order.id)}
                                            className={`${tile} border-primary/40 bg-primary-soft hover:border-primary`}
                                        >
                                            <p className="truncate font-medium text-slate-900">
                                                {table.order.title}
                                            </p>
                                            <OrderDetails order={table.order} />
                                        </Link>
                                    ) : (
                                        <button
                                            key={table.id}
                                            type="button"
                                            onClick={() =>
                                                setOpening({
                                                    type: 'dine_in',
                                                    table,
                                                })
                                            }
                                            className={`${tile} border-slate-200 bg-white hover:border-slate-400`}
                                        >
                                            <p className="font-medium text-slate-900">
                                                {table.name}
                                            </p>
                                            <p className="flex items-center gap-1 text-xs text-slate-500">
                                                <Users className="size-3.5" />
                                                {table.seats}
                                            </p>
                                            <p className="mt-auto text-sm text-slate-500">
                                                Free
                                            </p>
                                        </button>
                                    ),
                                )}
                        </div>
                    </section>
                ))}
            </div>
            {opening && (
                <OpenOrderDialog
                    target={opening}
                    onClose={() => setOpening(null)}
                />
            )}
        </>
    );
}
