import { router } from '@inertiajs/react';
import { StickyNote, X } from 'lucide-react';
import { QuantityStepper } from '@/components/dining/quantity-stepper';
import type { BadgeTone } from '@/components/ui/badge';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { formatMoney, formatQuantity } from '@/lib/format';
import { cn } from '@/lib/utils';
import { cancel, serve, update } from '@/routes/order-items';
import type { OrderItem } from '@/types/dining';

const statusTones: Record<OrderItem['status'], BadgeTone> = {
    new: 'amber',
    sent: 'blue',
    preparing: 'violet',
    ready: 'green',
    served: 'gray',
    cancelled: 'red',
};

const quiet = { only: ['order'], preserveScroll: true, preserveState: true };

/**
 * One line of the order: quantity and note while it is not sent, its progress afterwards.
 */
export function OrderItemRow({
    item,
    isOpen,
    onNote,
    onCancel,
}: {
    item: OrderItem;
    isOpen: boolean;
    onNote: () => void;
    onCancel: () => void;
}) {
    const isCancelled = item.status === 'cancelled';
    const isDraft = isOpen && item.status === 'new' && !item.paid;

    return (
        <li
            className={cn(
                'px-4 py-3 text-sm',
                (item.paid || isCancelled) && 'bg-slate-50',
            )}
        >
            <div className="flex justify-between gap-3">
                <div className="min-w-0">
                    <p
                        className={cn(
                            'font-medium text-slate-900',
                            isCancelled && 'text-slate-500 line-through',
                        )}
                    >
                        {!isDraft && `${formatQuantity(item.quantity)} × `}
                        {item.name}
                        {item.unit_name && ` (${item.unit_name})`}
                    </p>
                    {item.modifiers.length > 0 && (
                        <p className="text-slate-600">
                            {item.modifiers.join(', ')}
                        </p>
                    )}
                    {item.notes && (
                        <p className="text-amber-800">{item.notes}</p>
                    )}
                    {item.cancel_reason && (
                        <p className="text-slate-500">{item.cancel_reason}</p>
                    )}
                </div>
                <p
                    className={cn(
                        'tabular-nums',
                        isCancelled && 'text-slate-500 line-through',
                    )}
                >
                    {formatMoney(item.total)}
                </p>
            </div>
            <div className="mt-2 flex items-center gap-2">
                {isDraft ? (
                    <QuantityStepper
                        label={item.name}
                        value={item.quantity}
                        min={1}
                        onChange={(quantity) =>
                            router.put(update.url(item.id), { quantity }, quiet)
                        }
                    />
                ) : (
                    <Badge tone={statusTones[item.status]}>
                        {item.status_label}
                    </Badge>
                )}
                {item.paid && <Badge tone="green">Paid</Badge>}
                <div className="ml-auto flex gap-1">
                    {item.status === 'ready' && (
                        <Button
                            size="sm"
                            onClick={() =>
                                router.post(serve.url(item.id), {}, quiet)
                            }
                        >
                            Served
                        </Button>
                    )}
                    {isDraft && (
                        <Button
                            variant="ghost"
                            size="icon"
                            aria-label={`Note for ${item.name}`}
                            onClick={onNote}
                        >
                            <StickyNote />
                        </Button>
                    )}
                    {isOpen && !item.paid && !isCancelled && (
                        <Button
                            variant="ghost"
                            size="icon"
                            aria-label={`Remove ${item.name}`}
                            onClick={() =>
                                isDraft
                                    ? router.post(
                                          cancel.url(item.id),
                                          {},
                                          quiet,
                                      )
                                    : onCancel()
                            }
                        >
                            <X />
                        </Button>
                    )}
                </div>
            </div>
        </li>
    );
}
