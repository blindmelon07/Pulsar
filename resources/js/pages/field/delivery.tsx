import { DeliveryCompletionForm } from '@/components/distribution/delivery-completion-form';
import { Badge } from '@/components/ui/badge';
import { Card } from '@/components/ui/card';
import { FieldLayout } from '@/layouts/field-layout';
import { formatMoney, formatQuantity } from '@/lib/format';
import { complete } from '@/routes/field/deliveries';
import { show as showTrip } from '@/routes/field/trips';

type Delivery = {
    id: number;
    number: string;
    trip_id: number;
    status: string;
    status_label: string;
    can_complete: boolean;
    customer: { name: string; address: string | null; phone: string | null };
    sale: { number: string; balance: string };
};

export default function FieldDelivery({
    delivery,
    items,
}: {
    delivery: Delivery;
    items: { id: number; name: string; unit: string; quantity: number }[];
}) {
    return (
        <FieldLayout
            title={delivery.number}
            backHref={showTrip.url(delivery.trip_id)}
        >
            <Card className="p-4">
                <div className="flex items-start justify-between gap-3">
                    <div>
                        <p className="font-semibold">
                            {delivery.customer.name}
                        </p>
                        {delivery.customer.address && (
                            <p className="text-sm text-slate-500">
                                {delivery.customer.address}
                            </p>
                        )}
                        <p className="mt-1 text-sm">
                            Invoice {delivery.sale.number}
                            {Number(delivery.sale.balance) > 0 && (
                                <span className="font-medium text-amber-700">
                                    {' '}
                                    · collect{' '}
                                    {formatMoney(delivery.sale.balance)}
                                </span>
                            )}
                        </p>
                    </div>
                    <Badge>{delivery.status_label}</Badge>
                </div>
            </Card>

            {delivery.can_complete ? (
                <Card className="p-4">
                    <DeliveryCompletionForm
                        url={complete.url(delivery.id)}
                        items={items}
                    />
                </Card>
            ) : (
                <Card className="p-4">
                    <p className="mb-3 text-sm text-slate-500">
                        {delivery.status === 'in_transit' ||
                        delivery.status === 'loaded'
                            ? 'This delivery opens when the trip is on the road.'
                            : 'This delivery is already completed.'}
                    </p>
                    <ul className="divide-y divide-slate-100 text-sm">
                        {items.map((item) => (
                            <li
                                key={item.id}
                                className="flex justify-between py-2"
                            >
                                <span>{item.name}</span>
                                <span className="tabular-nums">
                                    {formatQuantity(item.quantity)} {item.unit}
                                </span>
                            </li>
                        ))}
                    </ul>
                </Card>
            )}
        </FieldLayout>
    );
}
