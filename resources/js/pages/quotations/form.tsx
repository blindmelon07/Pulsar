import { useForm } from '@inertiajs/react';
import { FileText } from 'lucide-react';
import type { FormEvent } from 'react';
import { PageHeader } from '@/components/page-header';
import { CartTable } from '@/components/sales/cart-table';
import { CustomerPicker } from '@/components/sales/customer-picker';
import { ProductSearch } from '@/components/sales/product-search';
import { Button } from '@/components/ui/button';
import { Card, CardBody, CardHeader } from '@/components/ui/card';
import { Field } from '@/components/ui/field';
import { Input, Select, Textarea } from '@/components/ui/input';
import { formatMoney } from '@/lib/format';
import {
    cartItemsPayload,
    fromCents,
    newCartLine,
    priceCart,
} from '@/lib/pricing';
import { index, show, store, update } from '@/routes/quotations';
import type { Option } from '@/types';
import type {
    CartLine,
    DiscountTypeValue,
    LookupCustomer,
    LookupProduct,
} from '@/types/sales';

type QuotationItem = {
    product_unit_id: number | null;
    quantity: number;
    discount_type: DiscountTypeValue | null;
    discount_value: string;
    product: LookupProduct | null;
};

type EditableQuotation = {
    id: number;
    number: string;
    customer: LookupCustomer;
    valid_until: string | null;
    order_discount_type: DiscountTypeValue | null;
    order_discount_value: string;
    delivery_fee: string;
    notes: string | null;
    items: QuotationItem[];
};

type QuotationForm = {
    customer: LookupCustomer | null;
    valid_until: string;
    lines: CartLine[];
    order_discount_type: DiscountTypeValue | '';
    order_discount_value: string;
    delivery_fee: string;
    notes: string;
};

export default function QuotationFormPage({
    quotation,
}: {
    quotation: EditableQuotation | null;
    discountTypes: Option[];
}) {
    const form = useForm<QuotationForm>({
        customer: quotation?.customer ?? null,
        valid_until: quotation?.valid_until ?? '',
        lines: (quotation?.items ?? [])
            .filter((item) => item.product !== null)
            .map((item) => ({
                ...newCartLine(
                    item.product as LookupProduct,
                    item.product_unit_id,
                ),
                quantity: String(item.quantity),
                discount_type: item.discount_type ?? '',
                discount_value: item.discount_type ? item.discount_value : '',
            })),
        order_discount_type: quotation?.order_discount_type ?? '',
        order_discount_value:
            quotation && Number(quotation.order_discount_value) > 0
                ? quotation.order_discount_value
                : '',
        delivery_fee:
            quotation && Number(quotation.delivery_fee) > 0
                ? quotation.delivery_fee
                : '',
        notes: quotation?.notes ?? '',
    });
    const { data, setData, processing, errors, transform } = form;
    const errorMap = errors as Record<string, string | undefined>;
    const cart = priceCart(data.lines, data);

    function addProduct(product: LookupProduct, productUnitId: number | null) {
        setData('lines', [...data.lines, newCartLine(product, productUnitId)]);
    }

    function submit(event: FormEvent) {
        event.preventDefault();
        transform((current) => ({
            customer_id: current.customer?.id ?? null,
            valid_until: current.valid_until || null,
            items: cartItemsPayload(current.lines),
            order_discount_type: current.order_discount_type || null,
            order_discount_value: current.order_discount_value || 0,
            delivery_fee: current.delivery_fee || 0,
            notes: current.notes || null,
        }));

        if (quotation) {
            form.put(update.url(quotation.id));
        } else {
            form.post(store.url());
        }
    }

    return (
        <>
            <PageHeader
                title={quotation ? `Edit ${quotation.number}` : 'New quotation'}
                description="Prices come from the catalog when saved. Saving sends the quotation for approval."
                backHref={quotation ? show.url(quotation.id) : index.url()}
            />
            <form onSubmit={submit} className="grid gap-6 lg:grid-cols-3">
                <div className="flex flex-col gap-6 lg:col-span-2">
                    <Card>
                        <CardBody className="grid gap-4 sm:grid-cols-2">
                            <Field
                                label="Customer"
                                error={errorMap.customer_id}
                                className="sm:col-span-2"
                                required
                            >
                                <CustomerPicker
                                    value={data.customer}
                                    onChange={(customer) =>
                                        setData('customer', customer)
                                    }
                                />
                            </Field>
                            <Field
                                label="Valid until"
                                error={errorMap.valid_until}
                            >
                                <Input
                                    type="date"
                                    value={data.valid_until}
                                    onChange={(e) =>
                                        setData('valid_until', e.target.value)
                                    }
                                />
                            </Field>
                        </CardBody>
                    </Card>
                    <Card>
                        <CardHeader title="Items" />
                        <div className="border-b border-slate-100 p-4">
                            <ProductSearch onPick={addProduct} />
                        </div>
                        {data.lines.length === 0 ? (
                            <p className="p-5 text-sm text-slate-500">
                                Search above to add products.
                            </p>
                        ) : (
                            <CartTable
                                lines={data.lines}
                                onChange={(lines) => setData('lines', lines)}
                                errors={errorMap}
                            />
                        )}
                        {errorMap.items && (
                            <p className="px-5 pb-4 text-sm text-red-600">
                                {errorMap.items}
                            </p>
                        )}
                    </Card>
                </div>
                <div className="flex flex-col gap-6">
                    <Card>
                        <CardBody className="flex flex-col gap-4">
                            <Field label="Order discount">
                                <div className="flex gap-2">
                                    <Select
                                        aria-label="Order discount type"
                                        className="w-36"
                                        value={data.order_discount_type}
                                        onChange={(e) =>
                                            setData(
                                                'order_discount_type',
                                                e.target
                                                    .value as QuotationForm['order_discount_type'],
                                            )
                                        }
                                    >
                                        <option value="">None</option>
                                        <option value="flat">Amount (₱)</option>
                                        <option value="percent">
                                            Percent (%)
                                        </option>
                                    </Select>
                                    <Input
                                        aria-label="Order discount value"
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
                            <Field label="Delivery fee">
                                <Input
                                    type="number"
                                    min="0"
                                    step="0.01"
                                    value={data.delivery_fee}
                                    onChange={(e) =>
                                        setData('delivery_fee', e.target.value)
                                    }
                                />
                            </Field>
                            <Field label="Notes / terms">
                                <Textarea
                                    value={data.notes}
                                    onChange={(e) =>
                                        setData('notes', e.target.value)
                                    }
                                />
                            </Field>
                            <div className="flex flex-col gap-1.5 rounded-lg bg-slate-50 p-3 text-sm">
                                <div className="flex justify-between">
                                    <span className="text-slate-500">
                                        Subtotal
                                    </span>
                                    <span className="tabular-nums">
                                        {formatMoney(fromCents(cart.subtotal))}
                                    </span>
                                </div>
                                {cart.discountTotal > 0 && (
                                    <div className="flex justify-between text-emerald-700">
                                        <span>Discounts</span>
                                        <span className="tabular-nums">
                                            −
                                            {formatMoney(
                                                fromCents(cart.discountTotal),
                                            )}
                                        </span>
                                    </div>
                                )}
                                {cart.deliveryFee > 0 && (
                                    <div className="flex justify-between">
                                        <span className="text-slate-500">
                                            Delivery
                                        </span>
                                        <span className="tabular-nums">
                                            {formatMoney(
                                                fromCents(cart.deliveryFee),
                                            )}
                                        </span>
                                    </div>
                                )}
                                <div className="flex justify-between border-t border-slate-200 pt-2 text-base font-semibold">
                                    <span>Total</span>
                                    <span className="tabular-nums">
                                        {formatMoney(fromCents(cart.total))}
                                    </span>
                                </div>
                            </div>
                            {errorMap.quotation && (
                                <p className="text-sm text-red-600">
                                    {errorMap.quotation}
                                </p>
                            )}
                            <Button type="submit" disabled={processing}>
                                <FileText />
                                {quotation
                                    ? 'Save and resubmit'
                                    : 'Save quotation'}
                            </Button>
                        </CardBody>
                    </Card>
                </div>
            </form>
        </>
    );
}
