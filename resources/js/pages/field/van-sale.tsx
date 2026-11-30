import { useForm, usePage } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { useEffect, useState } from 'react';
import { CartTable } from '@/components/sales/cart-table';
import { CustomerPicker } from '@/components/sales/customer-picker';
import { ProductSearch } from '@/components/sales/product-search';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Dialog } from '@/components/ui/dialog';
import { Field } from '@/components/ui/field';
import { Input, Select } from '@/components/ui/input';
import { FieldLayout } from '@/layouts/field-layout';
import { formatMoney } from '@/lib/format';
import {
    cartItemsPayload,
    fromCents,
    newCartLine,
    priceCart,
    toCents,
} from '@/lib/pricing';
import { home } from '@/routes/field';
import { store } from '@/routes/field/van-sale';
import type { Option } from '@/types';
import type {
    CartLine,
    CompletedSale,
    LookupCustomer,
    LookupProduct,
} from '@/types/sales';

type VanSaleForm = {
    lines: CartLine[];
    customer: LookupCustomer | null;
    method: string;
    amount: string;
    reference: string;
};

const emptySale: VanSaleForm = {
    lines: [],
    customer: null,
    method: 'cash',
    amount: '',
    reference: '',
};

export default function FieldVanSale({
    van,
    paymentMethods,
}: {
    van: { id: number; name: string };
    paymentMethods: Option[];
}) {
    const { flash } = usePage();
    const [completed, setCompleted] = useState<CompletedSale | null>(null);
    const form = useForm<VanSaleForm>(emptySale);
    const { data, setData, processing, errors } = form;
    const errorMap = errors as Record<string, string | undefined>;
    const cart = priceCart(data.lines, {
        order_discount_type: '',
        order_discount_value: '',
        delivery_fee: '',
    });
    const tendered = toCents(data.amount);
    const change =
        data.method === 'cash' ? Math.max(0, tendered - cart.amountDue) : 0;

    useEffect(() => {
        if (flash.completedSale) {
            setCompleted(flash.completedSale);
        }
    }, [flash.completedSale]);

    function addProduct(product: LookupProduct, unitId: number | null) {
        setData('lines', [...data.lines, newCartLine(product, unitId)]);
    }

    function submit(event: FormEvent) {
        event.preventDefault();
        form.transform((current) => ({
            items: cartItemsPayload(current.lines),
            customer_id: current.customer?.id ?? null,
            payments:
                toCents(current.amount) > 0
                    ? [
                          {
                              method: current.method,
                              amount: current.amount,
                              reference: current.reference || null,
                          },
                      ]
                    : [],
        }));
        form.post(store.url(), {
            preserveScroll: true,
            onSuccess: () => form.reset(),
        });
    }

    const generalErrors = Object.entries(errorMap)
        .filter(([key]) => !key.startsWith('items.'))
        .map(([, message]) => message);

    return (
        <FieldLayout title={`Van sale · ${van.name}`} backHref={home.url()}>
            <ProductSearch warehouseId={van.id} onPick={addProduct} />
            <Card>
                {data.lines.length === 0 ? (
                    <p className="p-6 text-center text-sm text-slate-500">
                        Scan or search to add products from the van.
                    </p>
                ) : (
                    <CartTable
                        lines={data.lines}
                        onChange={(lines) => setData('lines', lines)}
                        errors={errorMap}
                        showStock
                    />
                )}
            </Card>

            <form onSubmit={submit} className="flex flex-col gap-3">
                <Card className="flex flex-col gap-3 p-4">
                    <Field
                        label="Customer"
                        hint="Optional for cash sales. Required to charge to an account."
                        error={errorMap.customer_id}
                    >
                        <CustomerPicker
                            value={data.customer}
                            onChange={(customer) =>
                                setData('customer', customer)
                            }
                        />
                    </Field>
                    <div className="flex items-end justify-between border-t border-slate-100 pt-3">
                        <span className="text-slate-600">Total</span>
                        <span className="text-2xl font-bold tabular-nums">
                            {formatMoney(fromCents(cart.amountDue))}
                        </span>
                    </div>
                    <div className="grid grid-cols-2 gap-3">
                        <Field label="Paid by">
                            <Select
                                className="h-11"
                                value={data.method}
                                onChange={(e) =>
                                    setData('method', e.target.value)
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
                        <Field label="Amount">
                            <Input
                                type="number"
                                inputMode="decimal"
                                min="0"
                                step="0.01"
                                className="h-11 text-right text-base"
                                value={data.amount}
                                onChange={(e) =>
                                    setData('amount', e.target.value)
                                }
                            />
                        </Field>
                    </div>
                    {data.method !== 'cash' && (
                        <Field label="Reference no.">
                            <Input
                                value={data.reference}
                                onChange={(e) =>
                                    setData('reference', e.target.value)
                                }
                            />
                        </Field>
                    )}
                    {change > 0 && (
                        <p className="text-right text-lg font-semibold text-emerald-700">
                            Change {formatMoney(fromCents(change))}
                        </p>
                    )}
                    {generalErrors.length > 0 && (
                        <div className="rounded-lg bg-red-50 p-3 text-sm text-red-700">
                            {generalErrors.map((message) => (
                                <p key={message}>{message}</p>
                            ))}
                        </div>
                    )}
                </Card>
                <Button
                    type="submit"
                    className="h-14 text-base"
                    disabled={processing || data.lines.length === 0}
                >
                    Complete van sale
                </Button>
            </form>

            <Dialog
                open={completed !== null}
                onClose={() => setCompleted(null)}
                title={`Sale ${completed?.number ?? ''} done`}
            >
                {completed && (
                    <div className="flex flex-col gap-4 text-center">
                        <p className="text-sm text-slate-500">Change</p>
                        <p className="text-4xl font-bold text-emerald-700 tabular-nums">
                            {formatMoney(completed.change)}
                        </p>
                        <p className="text-sm text-slate-500">
                            Total {formatMoney(completed.total)}
                        </p>
                        <Button onClick={() => setCompleted(null)}>
                            Next sale
                        </Button>
                    </div>
                )}
            </Dialog>
        </FieldLayout>
    );
}
