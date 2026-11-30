import { Link } from '@inertiajs/react';
import { MapPin } from 'lucide-react';
import { DeliveryCompletionForm } from '@/components/distribution/delivery-completion-form';
import { PageHeader } from '@/components/page-header';
import type { BadgeTone } from '@/components/ui/badge';
import { Badge } from '@/components/ui/badge';
import { Card, CardBody, CardHeader } from '@/components/ui/card';
import { Table, TBody, TD, TH, THead, TR } from '@/components/ui/table';
import { formatDateTime, formatMoney, formatQuantity } from '@/lib/format';
import { complete, index, proof } from '@/routes/deliveries';
import { show as showSale } from '@/routes/sales';
import { show as showTrip } from '@/routes/trips';

type Delivery = {
    id: number;
    number: string;
    status: string;
    status_label: string;
    is_open: boolean;
    can_complete: boolean;
    customer: {
        id: number;
        code: string;
        name: string;
        address: string | null;
        phone: string | null;
    };
    sale: { id: number; number: string; amount_due: string; balance: string };
    trip: { id: number; number: string } | null;
    received_by: string | null;
    has_signature: boolean;
    has_photo: boolean;
    latitude: string | null;
    longitude: string | null;
    delivered_at: string | null;
    failure_reason: string | null;
    sale_return: { id: number; number: string; total: string } | null;
    returned_at: string | null;
    notes: string | null;
};

type Item = {
    id: number;
    sku: string;
    name: string;
    unit: string;
    quantity: number;
    delivered_quantity: number | null;
};

const tones: Record<string, BadgeTone> = {
    pending: 'gray',
    picked: 'blue',
    loaded: 'violet',
    in_transit: 'amber',
    delivered: 'green',
    partially_delivered: 'amber',
    failed: 'red',
    returned: 'red',
};

export default function DeliveryShow({
    delivery,
    items,
}: {
    delivery: Delivery;
    items: Item[];
}) {
    return (
        <>
            <PageHeader
                title={`Delivery ${delivery.number}`}
                description={`${delivery.customer.name}${delivery.customer.address ? ` · ${delivery.customer.address}` : ''}`}
                backHref={index.url()}
                actions={
                    <Badge tone={tones[delivery.status]}>
                        {delivery.status_label}
                    </Badge>
                }
            />
            <div className="grid gap-6 lg:grid-cols-3">
                <div className="flex flex-col gap-6 lg:col-span-2">
                    <Card>
                        <CardHeader title="Items" />
                        <Table>
                            <THead>
                                <tr>
                                    <TH>Product</TH>
                                    <TH className="text-right">To deliver</TH>
                                    <TH className="text-right">Delivered</TH>
                                </tr>
                            </THead>
                            <TBody>
                                {items.map((item) => (
                                    <TR key={item.id}>
                                        <TD>
                                            <span className="font-medium text-slate-900">
                                                {item.name}
                                            </span>
                                            <p className="text-xs text-slate-500">
                                                {item.sku}
                                            </p>
                                        </TD>
                                        <TD className="text-right tabular-nums">
                                            {formatQuantity(item.quantity)}{' '}
                                            {item.unit}
                                        </TD>
                                        <TD className="text-right tabular-nums">
                                            {item.delivered_quantity === null
                                                ? '—'
                                                : `${formatQuantity(item.delivered_quantity)} ${item.unit}`}
                                        </TD>
                                    </TR>
                                ))}
                            </TBody>
                        </Table>
                    </Card>

                    {!delivery.is_open && (
                        <Card>
                            <CardHeader title="Proof of delivery" />
                            <CardBody className="grid gap-4 sm:grid-cols-2">
                                <dl className="grid grid-cols-3 gap-y-2 text-sm">
                                    <dt className="text-slate-500">Time</dt>
                                    <dd className="col-span-2">
                                        {formatDateTime(delivery.delivered_at)}
                                    </dd>
                                    {delivery.received_by && (
                                        <>
                                            <dt className="text-slate-500">
                                                Received by
                                            </dt>
                                            <dd className="col-span-2">
                                                {delivery.received_by}
                                            </dd>
                                        </>
                                    )}
                                    {delivery.failure_reason && (
                                        <>
                                            <dt className="text-slate-500">
                                                Failed
                                            </dt>
                                            <dd className="col-span-2 text-red-700">
                                                {delivery.failure_reason}
                                            </dd>
                                        </>
                                    )}
                                    {delivery.latitude && (
                                        <>
                                            <dt className="text-slate-500">
                                                GPS
                                            </dt>
                                            <dd className="col-span-2">
                                                <a
                                                    href={`https://www.google.com/maps?q=${delivery.latitude},${delivery.longitude}`}
                                                    target="_blank"
                                                    rel="noreferrer"
                                                    className="inline-flex items-center gap-1 text-primary hover:underline"
                                                >
                                                    <MapPin className="size-3.5" />
                                                    {Number(
                                                        delivery.latitude,
                                                    ).toFixed(5)}
                                                    ,{' '}
                                                    {Number(
                                                        delivery.longitude,
                                                    ).toFixed(5)}
                                                </a>
                                            </dd>
                                        </>
                                    )}
                                    {delivery.sale_return && (
                                        <>
                                            <dt className="text-slate-500">
                                                Returned
                                            </dt>
                                            <dd className="col-span-2">
                                                {delivery.sale_return.number} ·{' '}
                                                {formatMoney(
                                                    delivery.sale_return.total,
                                                )}
                                            </dd>
                                        </>
                                    )}
                                </dl>
                                <div className="flex flex-col gap-3">
                                    {delivery.has_signature && (
                                        <img
                                            src={proof.url({
                                                delivery: delivery.id,
                                                type: 'signature',
                                            })}
                                            alt="Receiver's signature"
                                            className="h-28 rounded-lg border border-slate-200 bg-white object-contain"
                                        />
                                    )}
                                    {delivery.has_photo && (
                                        <img
                                            src={proof.url({
                                                delivery: delivery.id,
                                                type: 'photo',
                                            })}
                                            alt="Delivery photo"
                                            className="max-h-64 rounded-lg border border-slate-200 object-cover"
                                        />
                                    )}
                                </div>
                            </CardBody>
                        </Card>
                    )}
                </div>

                <div className="flex flex-col gap-6">
                    <Card>
                        <CardBody className="flex flex-col gap-1 text-sm">
                            <p>
                                Invoice{' '}
                                <Link
                                    href={showSale.url(delivery.sale.id)}
                                    className="font-medium text-primary hover:underline"
                                >
                                    {delivery.sale.number}
                                </Link>
                            </p>
                            <p className="text-slate-500">
                                Balance {formatMoney(delivery.sale.balance)}
                            </p>
                            {delivery.trip ? (
                                <p>
                                    Trip{' '}
                                    <Link
                                        href={showTrip.url(delivery.trip.id)}
                                        className="font-medium text-primary hover:underline"
                                    >
                                        {delivery.trip.number}
                                    </Link>
                                </p>
                            ) : (
                                <p className="text-slate-500">
                                    Not on a trip. Add it from a trip page, or
                                    complete it here for a pickup.
                                </p>
                            )}
                            {delivery.customer.phone && (
                                <p className="text-slate-500">
                                    {delivery.customer.phone}
                                </p>
                            )}
                        </CardBody>
                    </Card>
                    {delivery.can_complete && (
                        <Card>
                            <CardHeader
                                title="Complete delivery"
                                description={
                                    delivery.trip
                                        ? 'Usually done by the driver in the field app.'
                                        : 'For pickups and deliveries without a trip. Leftovers return to stock at once.'
                                }
                            />
                            <CardBody>
                                <DeliveryCompletionForm
                                    url={complete.url(delivery.id)}
                                    items={items.map((item) => ({
                                        id: item.id,
                                        name: item.name,
                                        unit: item.unit,
                                        quantity: item.quantity,
                                    }))}
                                />
                            </CardBody>
                        </Card>
                    )}
                </div>
            </div>
        </>
    );
}
