import { useForm } from '@inertiajs/react';
import { ArrowLeftRight } from 'lucide-react';
import type { FormEvent } from 'react';
import { PageHeader } from '@/components/page-header';
import { CartTable } from '@/components/sales/cart-table';
import { ProductSearch } from '@/components/sales/product-search';
import { Button } from '@/components/ui/button';
import { Card, CardBody, CardHeader } from '@/components/ui/card';
import { Field } from '@/components/ui/field';
import { Input, Select } from '@/components/ui/input';
import { formatMoney, formatQuantity } from '@/lib/format';
import {
    cartItemsPayload,
    fromCents,
    newCartLine,
    priceCart,
    toCents,
} from '@/lib/pricing';
import { show as showSale } from '@/routes/sales';
import { store } from '@/routes/sales/exchanges';
import type { Option } from '@/types';
import type { CartLine, LookupProduct } from '@/types/sales';

type ExchangeSale = {
    id: number;
    number: string;
    customer: string | null;
    warehouse_id: number;
    warehouse: string;
    balance: string;
};

type ReturnableItem = {
    id: number;
    name: string;
    sku: string;
    unit_name: string;
    returnable_quantity: number;
    refund_per_unit: string;
};

type ExchangeForm = {
    returns: Record<number, string>;
    lines: CartLine[];
    payment_method: string;
    payment_amount: string;
    payment_reference: string;
    refund_mode: string;
    reason: string;
    override_email: string;
    override_password: string;
};

function Row({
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
                    ? 'flex justify-between border-t border-slate-100 pt-2 font-semibold'
                    : 'flex justify-between text-sm'
            }
        >
            <span className={strong ? '' : 'text-slate-500'}>{label}</span>
            <span className="tabular-nums">
                {formatMoney(fromCents(cents))}
            </span>
        </div>
    );
}

export default function SaleExchange({
    sale,
    items,
    paymentMethods,
    refundModes,
    maxDiscountPercent,
    canOverrideDiscount,
}: {
    sale: ExchangeSale;
    items: ReturnableItem[];
    paymentMethods: Option[];
    refundModes: Option[];
    maxDiscountPercent: number;
    canOverrideDiscount: boolean;
}) {
    const form = useForm<ExchangeForm>({
        returns: Object.fromEntries(items.map((item) => [item.id, ''])),
        lines: [],
        payment_method: 'cash',
        payment_amount: '',
        payment_reference: '',
        refund_mode: 'cash',
        reason: '',
        override_email: '',
        override_password: '',
    });
    const { data, setData, errors, processing } = form;
    const allErrors = errors as Record<string, string | undefined>;

    const returnValue = items.reduce(
        (sum, item) =>
            sum +
            Math.round(
                toCents(item.refund_per_unit) *
                    Number(data.returns[item.id] || 0),
            ),
        0,
    );
    const cart = priceCart(data.lines, {
        order_discount_type: '',
        order_discount_value: '',
        delivery_fee: '',
    });
    const creditToBalance = Math.min(returnValue, toCents(sale.balance));
    const available = returnValue - creditToBalance;
    const difference = cart.amountDue - available;
    const needsOverride =
        !canOverrideDiscount && cart.discountPercent > maxDiscountPercent;
    const hasReturns = returnValue > 0;

    function addProduct(product: LookupProduct, productUnitId: number | null) {
        const existing = data.lines.find(
            (line) =>
                line.product.id === product.id &&
                line.product_unit_id === productUnitId &&
                !line.discount_type,
        );

        setData(
            'lines',
            existing
                ? data.lines.map((line) =>
                      line.key === existing.key
                          ? {
                                ...line,
                                quantity: String(
                                    Number(line.quantity || 0) + 1,
                                ),
                            }
                          : line,
                  )
                : [...data.lines, newCartLine(product, productUnitId)],
        );
    }

    function submit(event: FormEvent) {
        event.preventDefault();

        form.transform((current) => ({
            return_items: items.map((item) => ({
                sale_item_id: item.id,
                quantity: current.returns[item.id] || 0,
            })),
            items: cartItemsPayload(current.lines),
            payments:
                difference > 0
                    ? [
                          {
                              method: current.payment_method,
                              amount:
                                  current.payment_amount ||
                                  fromCents(difference).toFixed(2),
                              reference: current.payment_reference || null,
                          },
                      ]
                    : [],
            refund_mode: current.refund_mode,
            reason: current.reason,
            override: needsOverride
                ? {
                      email: current.override_email,
                      password: current.override_password,
                  }
                : null,
        }));
        form.post(store.url(sale.id), { preserveScroll: true });
    }

    return (
        <form onSubmit={submit}>
            <PageHeader
                title={`Exchange items from ${sale.number}`}
                description={`${sale.customer ?? 'Walk-in customer'} · ${sale.warehouse}. Returned stock comes back and the new items go out of the same warehouse.`}
                backHref={showSale.url(sale.id)}
            />

            <div className="grid gap-6 lg:grid-cols-3">
                <div className="flex flex-col gap-6 lg:col-span-2">
                    <Card>
                        <CardHeader
                            title="1. Items coming back"
                            description="Valued at what the customer paid, after discounts."
                        />
                        <ul className="divide-y divide-slate-100">
                            {items.map((item, index) => (
                                <li
                                    key={item.id}
                                    className="flex flex-wrap items-center gap-3 px-5 py-3"
                                >
                                    <div className="min-w-40 flex-1">
                                        <p className="font-medium text-slate-900">
                                            {item.name}
                                        </p>
                                        <p className="text-xs text-slate-500">
                                            {item.sku} · up to{' '}
                                            {formatQuantity(
                                                item.returnable_quantity,
                                            )}{' '}
                                            {item.unit_name} at{' '}
                                            {formatMoney(item.refund_per_unit)}
                                        </p>
                                        {allErrors[
                                            `return_items.${index}.quantity`
                                        ] && (
                                            <p className="text-xs text-red-600">
                                                {
                                                    allErrors[
                                                        `return_items.${index}.quantity`
                                                    ]
                                                }
                                            </p>
                                        )}
                                    </div>
                                    <Input
                                        type="number"
                                        min="0"
                                        step="any"
                                        max={item.returnable_quantity}
                                        className="w-28"
                                        placeholder="0"
                                        aria-label={`Quantity of ${item.name} coming back`}
                                        value={data.returns[item.id]}
                                        onChange={(e) =>
                                            setData('returns', {
                                                ...data.returns,
                                                [item.id]: e.target.value,
                                            })
                                        }
                                    />
                                </li>
                            ))}
                        </ul>
                        {(allErrors.return_items || allErrors.items) && (
                            <p className="px-5 pb-3 text-sm text-red-600">
                                {allErrors.return_items ?? allErrors.items}
                            </p>
                        )}
                    </Card>

                    <Card>
                        <CardHeader
                            title="2. Replacement items"
                            description="Priced at today's prices."
                        />
                        <div className="border-b border-slate-100 p-4">
                            <ProductSearch
                                warehouseId={sale.warehouse_id}
                                onPick={addProduct}
                            />
                        </div>
                        {data.lines.length === 0 ? (
                            <p className="p-5 text-sm text-slate-500">
                                Search or scan the items the customer is taking
                                instead.
                            </p>
                        ) : (
                            <CartTable
                                lines={data.lines}
                                onChange={(lines) => setData('lines', lines)}
                                errors={allErrors}
                                showStock
                            />
                        )}
                    </Card>
                </div>

                <Card className="self-start">
                    <CardHeader title="3. Settle the difference" />
                    <CardBody className="flex flex-col gap-4">
                        <div className="flex flex-col gap-2">
                            <Row
                                label="Value coming back"
                                cents={returnValue}
                            />
                            {creditToBalance > 0 && (
                                <Row
                                    label="Used to lower the unpaid balance"
                                    cents={-creditToBalance}
                                />
                            )}
                            <Row
                                label="Replacement items"
                                cents={cart.amountDue}
                            />
                            <Row
                                label={
                                    difference > 0
                                        ? 'Customer pays'
                                        : 'Refund to customer'
                                }
                                cents={Math.abs(difference)}
                                strong
                            />
                        </div>

                        {difference > 0 && data.lines.length > 0 && (
                            <div className="flex flex-col gap-3">
                                <Field label="Paid by">
                                    <Select
                                        value={data.payment_method}
                                        onChange={(e) =>
                                            setData(
                                                'payment_method',
                                                e.target.value,
                                            )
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
                                </Field>
                                <Field
                                    label="Amount received"
                                    hint={
                                        sale.customer
                                            ? 'Anything unpaid is charged to the customer.'
                                            : 'Walk-in exchanges must be paid in full.'
                                    }
                                >
                                    <Input
                                        type="number"
                                        min="0"
                                        step="0.01"
                                        placeholder={fromCents(
                                            difference,
                                        ).toFixed(2)}
                                        value={data.payment_amount}
                                        onChange={(e) =>
                                            setData(
                                                'payment_amount',
                                                e.target.value,
                                            )
                                        }
                                    />
                                </Field>
                                {data.payment_method !== 'cash' && (
                                    <Field
                                        label="Reference no."
                                        error={
                                            allErrors['payments.0.reference']
                                        }
                                    >
                                        <Input
                                            value={data.payment_reference}
                                            onChange={(e) =>
                                                setData(
                                                    'payment_reference',
                                                    e.target.value,
                                                )
                                            }
                                        />
                                    </Field>
                                )}
                            </div>
                        )}

                        {difference < 0 && (
                            <Field label="Refund by" error={errors.refund_mode}>
                                <Select
                                    value={data.refund_mode}
                                    onChange={(e) =>
                                        setData('refund_mode', e.target.value)
                                    }
                                >
                                    {refundModes.map((mode) => (
                                        <option
                                            key={mode.value}
                                            value={mode.value}
                                        >
                                            {mode.label}
                                        </option>
                                    ))}
                                </Select>
                            </Field>
                        )}

                        {needsOverride && (
                            <div className="flex flex-col gap-2 rounded-lg border border-amber-200 bg-amber-50 p-3">
                                <p className="text-xs font-medium text-amber-800">
                                    Discount is above your {maxDiscountPercent}%
                                    limit. A manager must approve.
                                </p>
                                <Input
                                    type="email"
                                    placeholder="Manager email"
                                    value={data.override_email}
                                    onChange={(e) =>
                                        setData(
                                            'override_email',
                                            e.target.value,
                                        )
                                    }
                                />
                                <Input
                                    type="password"
                                    placeholder="Manager password"
                                    value={data.override_password}
                                    onChange={(e) =>
                                        setData(
                                            'override_password',
                                            e.target.value,
                                        )
                                    }
                                />
                            </div>
                        )}

                        <Field label="Reason" error={errors.reason} required>
                            <Input
                                value={data.reason}
                                onChange={(e) =>
                                    setData('reason', e.target.value)
                                }
                                placeholder="e.g. Wrong size"
                            />
                        </Field>

                        {[
                            allErrors.payments,
                            allErrors.customer_id,
                            allErrors.override,
                            allErrors.sale,
                        ]
                            .filter(Boolean)
                            .map((message) => (
                                <p
                                    key={message}
                                    className="text-sm text-red-600"
                                >
                                    {message}
                                </p>
                            ))}

                        <Button
                            type="submit"
                            disabled={
                                processing ||
                                !hasReturns ||
                                data.lines.length === 0
                            }
                        >
                            <ArrowLeftRight />
                            Complete exchange
                        </Button>
                    </CardBody>
                </Card>
            </div>
        </form>
    );
}
