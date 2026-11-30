import type { PrintTrip } from '@/components/print-sheet';
import { PrintSheet } from '@/components/print-sheet';
import { formatMoney, formatQuantity } from '@/lib/format';

type Stop = {
    sequence: number;
    customer: string;
    address: string | null;
    phone: string | null;
    deliveries: {
        number: string;
        sale: string;
        balance: string;
        items: { name: string; quantity: number; unit: string }[];
    }[];
};

export default function LoadingSheet({
    trip,
    stops,
}: {
    trip: PrintTrip;
    stops: Stop[];
}) {
    return (
        <PrintSheet title="Loading sheet" trip={trip}>
            <div className="flex flex-col gap-4">
                {stops.map((stop) => (
                    <div
                        key={stop.sequence}
                        className="break-inside-avoid border border-slate-400 p-3"
                    >
                        <div className="flex justify-between gap-4">
                            <p className="font-semibold">
                                {stop.sequence}. {stop.customer}
                            </p>
                            <p className="text-xs">{stop.phone}</p>
                        </div>
                        {stop.address && (
                            <p className="text-xs text-slate-700">
                                {stop.address}
                            </p>
                        )}
                        {stop.deliveries.length === 0 ? (
                            <p className="mt-2 text-xs text-slate-600">
                                Visit only (no delivery).
                            </p>
                        ) : (
                            stop.deliveries.map((delivery) => (
                                <div key={delivery.number} className="mt-2">
                                    <p className="text-xs font-semibold">
                                        {delivery.number} for {delivery.sale}
                                        {Number(delivery.balance) > 0 && (
                                            <span className="ml-2 font-normal">
                                                · collect{' '}
                                                {formatMoney(delivery.balance)}
                                            </span>
                                        )}
                                    </p>
                                    <ul className="mt-1 grid grid-cols-2 gap-x-4 text-xs">
                                        {delivery.items.map((item, index) => (
                                            <li
                                                key={index}
                                                className="flex justify-between border-b border-dotted border-slate-400"
                                            >
                                                <span>☐ {item.name}</span>
                                                <span className="tabular-nums">
                                                    {formatQuantity(
                                                        item.quantity,
                                                    )}{' '}
                                                    {item.unit}
                                                </span>
                                            </li>
                                        ))}
                                    </ul>
                                </div>
                            ))
                        )}
                        <div className="mt-3 grid grid-cols-2 gap-6 text-[10px]">
                            <div className="border-t border-black pt-0.5">
                                Received by / signature
                            </div>
                            <div className="border-t border-black pt-0.5">
                                Time
                            </div>
                        </div>
                    </div>
                ))}
            </div>
        </PrintSheet>
    );
}
