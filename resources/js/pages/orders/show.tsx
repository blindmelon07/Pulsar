import { Link, router, usePage, usePoll } from '@inertiajs/react';
import { Banknote, Merge, Pencil, Printer, Send, X } from 'lucide-react';
import { useEffect, useState } from 'react';
import { ItemDialog } from '@/components/dining/item-dialog';
import { MenuPicker } from '@/components/dining/menu-picker';
import {
    CancelDialog,
    DetailsDialog,
    MergeDialog,
    NoteDialog,
} from '@/components/dining/order-dialogs';
import { OrderItemRow } from '@/components/dining/order-item-row';
import { PaymentDialog } from '@/components/dining/payment-dialog';
import { PageHeader } from '@/components/page-header';
import { Button, buttonClasses } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Dialog } from '@/components/ui/dialog';
import { elapsed, formatMoney } from '@/lib/format';
import { cn } from '@/lib/utils';
import { bill, index, send, ticket } from '@/routes/orders';
import { store as addItem } from '@/routes/orders/items';
import { index as posIndex } from '@/routes/pos';
import { receipt, show as showSale } from '@/routes/sales';
import type { IdName, Option } from '@/types';
import type { DiningOrder, MenuItem, OrderItem } from '@/types/dining';
import type { CompletedSale } from '@/types/sales';

const quiet = { only: ['order'], preserveScroll: true, preserveState: true };

type OpenDialog =
    | { name: 'details' | 'merge' | 'pay' | 'cancel-order' }
    | { name: 'cancel-item' | 'note'; item: OrderItem }
    | { name: 'add'; item: MenuItem };

export default function OrderShow({
    order,
    menu,
    freeTables,
    otherOrders,
    paymentMethods,
    maxDiscountPercent,
    can,
}: {
    order: DiningOrder;
    menu: MenuItem[];
    freeTables: IdName[];
    otherOrders: IdName[];
    paymentMethods: Option[];
    maxDiscountPercent: number;
    can: {
        pay: boolean;
        hasSession: boolean;
        overrideDiscount: boolean;
        receipt: boolean;
    };
}) {
    const { flash, props } = usePage();
    const [dialog, setDialog] = useState<OpenDialog | null>(null);
    const [completed, setCompleted] = useState<CompletedSale | null>(null);
    const [sending, setSending] = useState(false);
    usePoll(10_000, { only: ['order'] });

    useEffect(() => {
        if (flash.completedSale) {
            setCompleted(flash.completedSale);
        }
    }, [flash.completedSale]);

    const closeDialog = () => setDialog(null);
    const isOpen = order.status === 'open';
    const unsent = order.items.filter((item) => item.status === 'new').length;
    const hasPayable = order.items.some(
        (item) => !item.paid && item.status !== 'cancelled',
    );
    const lastRound = Math.max(
        0,
        ...order.items.map((item) => item.round ?? 0),
    );
    // Open dialogs show their own errors.
    const pageErrors = dialog
        ? []
        : Object.values((props.errors ?? {}) as Record<string, string>);
    const description = [
        order.type_label,
        order.number,
        order.server,
        isOpen ? elapsed(order.opened_at) : order.status_label,
        order.guests ? `${order.guests} guests` : null,
    ]
        .filter(Boolean)
        .join(' · ');

    function pick(item: MenuItem) {
        if (item.units.length > 0 || item.modifier_groups.length > 0) {
            setDialog({ name: 'add', item });

            return;
        }

        router.post(
            addItem.url(order.id),
            { product_id: item.id, quantity: 1 },
            quiet,
        );
    }

    function sendRound() {
        router.post(
            send.url(order.id),
            {},
            {
                ...quiet,
                onStart: () => setSending(true),
                onFinish: () => setSending(false),
            },
        );
    }

    return (
        <>
            <PageHeader
                title={order.title}
                description={description}
                backHref={index.url()}
                actions={
                    isOpen && (
                        <>
                            <Button
                                variant="outline"
                                onClick={() => setDialog({ name: 'details' })}
                            >
                                <Pencil />
                                Table & details
                            </Button>
                            {otherOrders.length > 0 && (
                                <Button
                                    variant="outline"
                                    onClick={() => setDialog({ name: 'merge' })}
                                >
                                    <Merge />
                                    Merge
                                </Button>
                            )}
                            <Button
                                variant="outline"
                                onClick={() =>
                                    setDialog({ name: 'cancel-order' })
                                }
                            >
                                <X />
                                Cancel order
                            </Button>
                        </>
                    )
                }
            />
            <div
                className={cn(
                    'grid items-start gap-6',
                    isOpen ? 'lg:grid-cols-[1fr_24rem]' : 'max-w-xl',
                )}
            >
                {isOpen && (
                    <div className="min-w-0">
                        <MenuPicker menu={menu} onPick={pick} />
                        <a
                            href="#current-order"
                            className={buttonClasses(
                                'primary',
                                'md',
                                'sticky bottom-4 mt-4 flex h-12 w-full shadow-lg lg:hidden',
                            )}
                        >
                            View order · {formatMoney(order.total)}
                        </a>
                    </div>
                )}

                <div
                    id="current-order"
                    className={cn(
                        'scroll-mt-20',
                        isOpen && 'lg:sticky lg:top-4',
                    )}
                >
                    <Card>
                        <ul className="max-h-[55vh] divide-y divide-slate-100 overflow-y-auto">
                            {order.items.length === 0 && (
                                <li className="px-4 py-12 text-center text-sm text-slate-500">
                                    {isOpen
                                        ? 'Tap items on the menu to add them.'
                                        : 'No items.'}
                                </li>
                            )}
                            {order.items.map((item) => (
                                <OrderItemRow
                                    key={item.id}
                                    item={item}
                                    isOpen={isOpen}
                                    onNote={() =>
                                        setDialog({ name: 'note', item })
                                    }
                                    onCancel={() =>
                                        setDialog({ name: 'cancel-item', item })
                                    }
                                />
                            ))}
                        </ul>
                        <div className="flex flex-col gap-3 border-t border-slate-200 p-4 text-sm">
                            {order.cancel_reason && (
                                <p className="text-slate-600">
                                    {order.cancel_reason}
                                </p>
                            )}
                            {isOpen && (
                                <div>
                                    {Number(order.service_charge) > 0 && (
                                        <div className="flex justify-between text-slate-600">
                                            <span>
                                                Service charge (
                                                {order.service_charge_percent}%)
                                            </span>
                                            <span className="tabular-nums">
                                                {formatMoney(
                                                    order.service_charge,
                                                )}
                                            </span>
                                        </div>
                                    )}
                                    <div className="flex items-end justify-between">
                                        <span className="font-medium">
                                            To pay
                                        </span>
                                        <span className="text-2xl font-bold text-slate-900 tabular-nums">
                                            {formatMoney(order.total)}
                                        </span>
                                    </div>
                                </div>
                            )}
                            {pageErrors.map((message) => (
                                <p key={message} className="text-red-600">
                                    {message}
                                </p>
                            ))}
                            {isOpen && (
                                <Button
                                    className="h-12"
                                    disabled={sending || unsent === 0}
                                    onClick={sendRound}
                                >
                                    <Send />
                                    Send order{unsent > 0 && ` (${unsent})`}
                                </Button>
                            )}
                            {isOpen && can.pay && can.hasSession && (
                                <Button
                                    variant="outline"
                                    className="h-12"
                                    disabled={!hasPayable}
                                    onClick={() => setDialog({ name: 'pay' })}
                                >
                                    <Banknote />
                                    Take payment
                                </Button>
                            )}
                            {isOpen && can.pay && !can.hasSession && (
                                <Link
                                    href={posIndex.url()}
                                    className={buttonClasses(
                                        'outline',
                                        'md',
                                        'h-12',
                                    )}
                                >
                                    Open a register to take payment
                                </Link>
                            )}
                            <div className="flex flex-wrap gap-2">
                                {isOpen && hasPayable && (
                                    <a
                                        href={bill.url(order.id)}
                                        target="_blank"
                                        rel="noreferrer"
                                        className={buttonClasses('ghost', 'sm')}
                                    >
                                        <Printer />
                                        Print bill
                                    </a>
                                )}
                                {lastRound > 0 && (
                                    <a
                                        href={ticket.url(order.id)}
                                        target="_blank"
                                        rel="noreferrer"
                                        className={buttonClasses('ghost', 'sm')}
                                    >
                                        <Printer />
                                        Print ticket, round {lastRound}
                                    </a>
                                )}
                            </div>
                            {order.sales.length > 0 && (
                                <div className="border-t border-slate-100 pt-3">
                                    <p className="mb-1 font-medium">Paid</p>
                                    {order.sales.map((sale) => (
                                        <div
                                            key={sale.id}
                                            className="flex justify-between"
                                        >
                                            {can.receipt ? (
                                                <Link
                                                    href={showSale.url(sale.id)}
                                                    className="text-primary hover:underline"
                                                >
                                                    {sale.number}
                                                </Link>
                                            ) : (
                                                <span>{sale.number}</span>
                                            )}
                                            <span className="tabular-nums">
                                                {sale.voided
                                                    ? 'Voided'
                                                    : formatMoney(
                                                          sale.amount_due,
                                                      )}
                                            </span>
                                        </div>
                                    ))}
                                </div>
                            )}
                        </div>
                    </Card>
                </div>
            </div>

            {dialog?.name === 'add' && (
                <ItemDialog
                    orderId={order.id}
                    item={dialog.item}
                    onClose={closeDialog}
                />
            )}
            {dialog?.name === 'details' && (
                <DetailsDialog
                    order={order}
                    freeTables={freeTables}
                    onClose={closeDialog}
                />
            )}
            {dialog?.name === 'merge' && (
                <MergeDialog
                    order={order}
                    otherOrders={otherOrders}
                    onClose={closeDialog}
                />
            )}
            {dialog?.name === 'cancel-order' && (
                <CancelDialog order={order} item={null} onClose={closeDialog} />
            )}
            {dialog?.name === 'cancel-item' && (
                <CancelDialog
                    order={order}
                    item={dialog.item}
                    onClose={closeDialog}
                />
            )}
            {dialog?.name === 'note' && (
                <NoteDialog item={dialog.item} onClose={closeDialog} />
            )}
            {dialog?.name === 'pay' && (
                <PaymentDialog
                    order={order}
                    paymentMethods={paymentMethods}
                    maxDiscountPercent={maxDiscountPercent}
                    canOverrideDiscount={can.overrideDiscount}
                    onClose={closeDialog}
                />
            )}
            <Dialog
                open={completed !== null}
                onClose={() => setCompleted(null)}
                title={`Sale ${completed?.number ?? ''} completed`}
            >
                {completed && (
                    <div className="flex flex-col gap-4">
                        <div className="rounded-xl bg-emerald-50 p-5 text-center text-emerald-800">
                            <p className="text-sm">Change</p>
                            <p className="text-4xl font-bold tabular-nums">
                                {formatMoney(completed.change)}
                            </p>
                            <p className="mt-1 text-sm">
                                Total {formatMoney(completed.total)}
                                {Number(completed.balance) > 0 &&
                                    ` · ${formatMoney(completed.balance)} charged to account`}
                            </p>
                        </div>
                        <div className="flex gap-2">
                            {can.receipt && (
                                <a
                                    href={receipt.url(completed.id)}
                                    target="_blank"
                                    rel="noreferrer"
                                    className={buttonClasses(
                                        'outline',
                                        'md',
                                        'flex-1',
                                    )}
                                >
                                    <Printer />
                                    Print receipt
                                </a>
                            )}
                            {isOpen ? (
                                <Button
                                    className="flex-1"
                                    onClick={() => setCompleted(null)}
                                >
                                    Back to order
                                </Button>
                            ) : (
                                <Link
                                    href={index.url()}
                                    className={buttonClasses(
                                        'primary',
                                        'md',
                                        'flex-1',
                                    )}
                                >
                                    Back to tables
                                </Link>
                            )}
                        </div>
                    </div>
                )}
            </Dialog>
        </>
    );
}
