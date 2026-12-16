import { ReceiptPaper } from '@/components/receipt-paper';
import { formatDateTime, formatQuantity } from '@/lib/format';
import type { OrderItem } from '@/types/dining';

type Station = {
    station: string;
    sent_at: string | null;
    server: string;
    items: OrderItem[];
};

export default function KitchenTicket({
    order,
    round,
    stations,
}: {
    order: {
        number: string;
        title: string;
        type: string;
        guests: number | null;
    };
    round: number;
    stations: Station[];
}) {
    return (
        <ReceiptPaper title={`Ticket ${order.number}`}>
            {stations.length === 0 && (
                <p className="text-center text-sm text-slate-600">
                    Nothing in this round needs a ticket.
                </p>
            )}
            {stations.map((station) => (
                <div
                    key={station.station}
                    className="mx-auto mb-4 w-[80mm] break-after-page bg-white p-4 font-mono text-black shadow last:break-after-auto print:mb-0 print:shadow-none"
                >
                    <p className="text-center text-base font-bold uppercase">
                        {station.station}
                    </p>
                    <p className="text-center text-xl font-bold">
                        {order.title}
                    </p>
                    <p className="text-center text-xs">
                        {order.type} · {order.number} · Round {round}
                    </p>
                    <p className="text-center text-xs">
                        {formatDateTime(station.sent_at)} · {station.server}
                        {order.guests ? ` · ${order.guests} guests` : ''}
                    </p>
                    <div className="my-2 border-t border-dashed border-black" />
                    {station.items.map((item) => (
                        <div
                            key={item.id}
                            className="mb-2 flex gap-2 text-sm font-bold"
                        >
                            <span>{formatQuantity(item.quantity)}</span>
                            <div>
                                <p>
                                    {item.name}
                                    {item.unit_name && ` (${item.unit_name})`}
                                </p>
                                {item.modifiers.map((modifier) => (
                                    <p key={modifier} className="font-normal">
                                        - {modifier}
                                    </p>
                                ))}
                                {item.notes && <p>** {item.notes} **</p>}
                            </div>
                        </div>
                    ))}
                </div>
            ))}
        </ReceiptPaper>
    );
}
