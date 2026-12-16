import { useForm } from '@inertiajs/react';
import { Banknote, Plus, Trash2 } from 'lucide-react';
import type { FormEvent } from 'react';
import { QuantityStepper } from '@/components/dining/quantity-stepper';
import { CustomerPicker } from '@/components/sales/customer-picker';
import { Button } from '@/components/ui/button';
import { Dialog } from '@/components/ui/dialog';
import { Field } from '@/components/ui/field';
import { Checkbox, Input, Select } from '@/components/ui/input';
import { useCan } from '@/hooks/use-can';
import { formatMoney } from '@/lib/format';
import { discountAmount, fromCents, toCents } from '@/lib/pricing';
import { store } from '@/routes/orders/payments';
import type { Option } from '@/types';
import type { DiningOrder } from '@/types/dining';
import type { DiscountTypeValue, LookupCustomer } from '@/types/sales';

type Tender = { method: string; amount: string; reference: string };

type PaymentForm = {
    split: boolean;
    quantities: Record<number, number>;
    customer: LookupCustomer | null;
    order_discount_type: DiscountTypeValue | '';
    order_discount_value: string;
    payments: Tender[];
    override_email: string;
    override_password: string;
};

function Amount({
    label,
    cents,
    strong = false,
}: {
    label: string;
    cents: number;
    strong?: boolean;
}) {
    return (
        <div
            className={
                strong
                    ? 'flex items-end justify-between text-lg font-bold text-slate-900'
                    : 'flex justify-between text-slate-600'
            }
        >
            <span>{label}</span>
            <span className="tabular-nums">
                {formatMoney(fromCents(cents))}
            </span>
        </div>
    );
}

/**
 * Takes payment for the whole bill, or for chosen items when guests pay separately.
 */
export function PaymentDialog({
    order,
    paymentMethods,
    maxDiscountPercent,
    canOverrideDiscount,
    onClose,
}: {
    order: DiningOrder;
    paymentMethods: Option[];
    maxDiscountPercent: number;
    canOverrideDiscount: boolean;
    onClose: () => void;
}) {
    const can = useCan();
    const items = order.items.filter(
        (item) => !item.paid && item.status !== 'cancelled',
    );
    const { data, setData, post, processing, errors, transform } =
        useForm<PaymentForm>({
            split: false,
            quantities: {},
            customer: null,
            order_discount_type: '',
            order_discount_value: '',
            payments: [{ method: 'cash', amount: '', reference: '' }],
            override_email: '',
            override_password: '',
        });

    const selected = items
        .map((item) => ({
            ...item,
            quantity: data.split
                ? (data.quantities[item.id] ?? 0)
                : item.quantity,
        }))
        .filter((item) => item.quantity > 0);
    const subtotal = selected.reduce(
        (sum, item) =>
            sum + Math.round(toCents(item.unit_price) * item.quantity),
        0,
    );
    const discount = discountAmount(
        data.order_discount_type,
        data.order_discount_value,
        subtotal,
    );
    const service = Math.round(
        ((subtotal - discount) * order.service_charge_percent) / 100,
    );
    const due = subtotal - discount + service;
    const tendered = data.payments.reduce(
        (sum, row) => sum + toCents(row.amount),
        0,
    );
    const needsOverride =
        !canOverrideDiscount &&
        subtotal > 0 &&
        (discount / subtotal) * 100 > maxDiscountPercent;

    function setPayment(position: number, changes: Partial<Tender>) {
        setData(
            'payments',
            data.payments.map((row, index) =>
                index === position ? { ...row, ...changes } : row,
            ),
        );
    }

    function fillRemaining(position: number) {
        const others = data.payments.reduce(
            (sum, row, index) =>
                index === position ? sum : sum + toCents(row.amount),
            0,
        );
        setPayment(position, {
            amount: fromCents(Math.max(0, due - others)).toFixed(2),
        });
    }

    function submit(event: FormEvent) {
        event.preventDefault();
        transform((current) => ({
            items: selected.map((item) => ({
                id: item.id,
                quantity: item.quantity,
            })),
            customer_id: current.customer?.id ?? null,
            order_discount_type: current.order_discount_type || null,
            order_discount_value: current.order_discount_value || 0,
            payments: current.payments
                .filter((row) => toCents(row.amount) > 0)
                .map((row) => ({ ...row, reference: row.reference || null })),
            override: needsOverride
                ? {
                      email: current.override_email,
                      password: current.override_password,
                  }
                : null,
        }));
        post(store.url(order.id), {
            preserveScroll: true,
            preserveState: true,
            onSuccess: onClose,
        });
    }

    return (
        <Dialog
            open
            onClose={onClose}
            title={`Payment · ${order.title}`}
            className="max-w-xl"
        >
            <form onSubmit={submit} className="flex flex-col gap-5">
                <Checkbox
                    id="split"
                    label="Split the bill"
                    description="Choose the items this guest is paying for. The rest stays on the order."
                    checked={data.split}
                    onChange={(e) => setData('split', e.target.checked)}
                />
                {data.split && (
                    <ul className="flex flex-col gap-2 rounded-lg border border-slate-200 p-3">
                        {items.map((item) => (
                            <li
                                key={item.id}
                                className="flex items-center gap-3 text-sm"
                            >
                                <div className="min-w-0 flex-1">
                                    <p className="truncate text-slate-900">
                                        {item.name}
                                    </p>
                                    <p className="text-xs text-slate-500">
                                        {formatMoney(item.unit_price)} ×{' '}
                                        {item.quantity}
                                    </p>
                                </div>
                                <QuantityStepper
                                    label={item.name}
                                    value={data.quantities[item.id] ?? 0}
                                    max={item.quantity}
                                    onChange={(quantity) =>
                                        setData('quantities', {
                                            ...data.quantities,
                                            [item.id]: quantity,
                                        })
                                    }
                                />
                            </li>
                        ))}
                    </ul>
                )}
                <div className="grid gap-4 sm:grid-cols-2">
                    <Field label="Discount">
                        <div className="flex gap-2">
                            <Select
                                aria-label="Discount type"
                                value={data.order_discount_type}
                                onChange={(e) =>
                                    setData(
                                        'order_discount_type',
                                        e.target
                                            .value as PaymentForm['order_discount_type'],
                                    )
                                }
                            >
                                <option value="">None</option>
                                <option value="percent">Percent</option>
                                <option value="flat">Amount</option>
                            </Select>
                            <Input
                                aria-label="Discount value"
                                type="number"
                                min="0"
                                step="0.01"
                                disabled={!data.order_discount_type}
                                value={data.order_discount_value}
                                onChange={(e) =>
                                    setData(
                                        'order_discount_value',
                                        e.target.value,
                                    )
                                }
                            />
                        </div>
                    </Field>
                    {can('customers.view') && (
                        <Field
                            label="Customer"
                            hint="Needed only to charge to an account."
                        >
                            <CustomerPicker
                                value={data.customer}
                                placeholder="Optional"
                                onChange={(customer) =>
                                    setData('customer', customer)
                                }
                            />
                        </Field>
                    )}
                </div>
                <div className="flex flex-col gap-1 rounded-lg bg-slate-50 p-4 text-sm">
                    <Amount label="Subtotal" cents={subtotal} />
                    {discount > 0 && (
                        <Amount label="Discount" cents={-discount} />
                    )}
                    {service > 0 && (
                        <Amount
                            label={`Service charge (${order.service_charge_percent}%)`}
                            cents={service}
                        />
                    )}
                    <Amount label="Amount due" cents={due} strong />
                </div>
                <div className="flex flex-col gap-3">
                    {data.payments.map((row, position) => (
                        <div key={position} className="flex flex-wrap gap-2">
                            <Select
                                aria-label="Payment method"
                                className="w-36"
                                value={row.method}
                                onChange={(e) =>
                                    setPayment(position, {
                                        method: e.target.value,
                                    })
                                }
                            >
                                {paymentMethods.map((method) => (
                                    <option
                                        key={method.value}
                                        value={method.value}
                                    >
                                        {method.label}
                                    </option>
                                ))}
                            </Select>
                            <Input
                                aria-label="Amount received"
                                type="number"
                                min="0"
                                step="0.01"
                                placeholder="0.00"
                                className="w-32 flex-1 text-right tabular-nums"
                                value={row.amount}
                                onChange={(e) =>
                                    setPayment(position, {
                                        amount: e.target.value,
                                    })
                                }
                            />
                            <Button
                                variant="secondary"
                                onClick={() => fillRemaining(position)}
                            >
                                Exact
                            </Button>
                            {data.payments.length > 1 && (
                                <Button
                                    variant="ghost"
                                    size="icon"
                                    aria-label="Remove payment"
                                    onClick={() =>
                                        setData(
                                            'payments',
                                            data.payments.filter(
                                                (_, index) =>
                                                    index !== position,
                                            ),
                                        )
                                    }
                                >
                                    <Trash2 />
                                </Button>
                            )}
                            {row.method !== 'cash' && (
                                <Input
                                    aria-label="Reference number"
                                    placeholder="Reference no."
                                    value={row.reference}
                                    onChange={(e) =>
                                        setPayment(position, {
                                            reference: e.target.value,
                                        })
                                    }
                                />
                            )}
                        </div>
                    ))}
                    {data.payments.length < 5 && (
                        <Button
                            variant="ghost"
                            size="sm"
                            className="self-start"
                            onClick={() =>
                                setData('payments', [
                                    ...data.payments,
                                    {
                                        method: 'gcash',
                                        amount: '',
                                        reference: '',
                                    },
                                ])
                            }
                        >
                            <Plus />
                            Add another payment
                        </Button>
                    )}
                </div>
                {needsOverride && (
                    <div className="grid gap-2 rounded-lg border border-amber-200 bg-amber-50 p-3 sm:grid-cols-2">
                        <p className="text-sm text-amber-900 sm:col-span-2">
                            Discounts above {maxDiscountPercent}% need a
                            manager.
                        </p>
                        <Input
                            type="email"
                            aria-label="Manager email"
                            placeholder="Manager email"
                            autoComplete="off"
                            value={data.override_email}
                            onChange={(e) =>
                                setData('override_email', e.target.value)
                            }
                        />
                        <Input
                            type="password"
                            aria-label="Manager password"
                            placeholder="Manager password"
                            autoComplete="new-password"
                            value={data.override_password}
                            onChange={(e) =>
                                setData('override_password', e.target.value)
                            }
                        />
                    </div>
                )}
                {Object.values(errors).map((message) => (
                    <p key={message} className="text-sm text-red-600">
                        {message}
                    </p>
                ))}
                <Button
                    type="submit"
                    className="h-12 text-base"
                    disabled={processing || selected.length === 0}
                >
                    <Banknote />
                    {tendered > due
                        ? `Take payment · change ${formatMoney(fromCents(tendered - due))}`
                        : 'Take payment'}
                </Button>
            </form>
        </Dialog>
    );
}
