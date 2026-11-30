import type { PrintTrip } from '@/components/print-sheet';
import { PrintSheet } from '@/components/print-sheet';
import { formatMoney } from '@/lib/format';

type Stop = {
    sequence: number;
    customer: string;
    address: string | null;
    invoices: {
        number: string;
        sold_at: string;
        due_date: string | null;
        balance: string;
    }[];
};

export default function CollectionList({
    trip,
    stops,
}: {
    trip: PrintTrip;
    stops: Stop[];
}) {
    const total = stops.reduce(
        (sum, stop) =>
            sum +
            stop.invoices.reduce(
                (inner, invoice) => inner + Number(invoice.balance),
                0,
            ),
        0,
    );

    return (
        <PrintSheet title="Collection list" trip={trip}>
            {stops.length === 0 ? (
                <p className="py-6 text-center text-slate-500">
                    No open invoices for the customers on this trip.
                </p>
            ) : (
                <table className="w-full border-collapse">
                    <thead>
                        <tr className="border-b border-black text-left">
                            <th className="py-1.5 pr-2">Customer / invoice</th>
                            <th className="py-1.5 pr-2">Date</th>
                            <th className="py-1.5 pr-2">Due</th>
                            <th className="py-1.5 pr-2 text-right">Balance</th>
                            <th className="py-1.5 pr-2 text-right">
                                Collected
                            </th>
                            <th className="py-1.5">OR no.</th>
                        </tr>
                    </thead>
                    <tbody>
                        {stops.map((stop) => [
                            <tr
                                key={`stop-${stop.sequence}`}
                                className="bg-slate-100"
                            >
                                <td
                                    colSpan={6}
                                    className="py-1 pr-2 font-semibold"
                                >
                                    {stop.sequence}. {stop.customer}
                                    {stop.address && (
                                        <span className="ml-2 text-xs font-normal">
                                            {stop.address}
                                        </span>
                                    )}
                                </td>
                            </tr>,
                            ...stop.invoices.map((invoice) => (
                                <tr
                                    key={invoice.number}
                                    className="border-b border-slate-300"
                                >
                                    <td className="py-1.5 pr-2 pl-4">
                                        {invoice.number}
                                    </td>
                                    <td className="py-1.5 pr-2">
                                        {invoice.sold_at}
                                    </td>
                                    <td className="py-1.5 pr-2">
                                        {invoice.due_date ?? '—'}
                                    </td>
                                    <td className="py-1.5 pr-2 text-right tabular-nums">
                                        {formatMoney(invoice.balance)}
                                    </td>
                                    <td className="border-b border-black py-1.5 pr-2" />
                                    <td className="border-b border-black py-1.5" />
                                </tr>
                            )),
                        ])}
                        <tr className="font-semibold">
                            <td colSpan={3} className="py-2">
                                Total to collect
                            </td>
                            <td className="py-2 pr-2 text-right tabular-nums">
                                {formatMoney(total)}
                            </td>
                            <td colSpan={2} />
                        </tr>
                    </tbody>
                </table>
            )}
        </PrintSheet>
    );
}
