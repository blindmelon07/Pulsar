import type { PrintTrip } from '@/components/print-sheet';
import { PrintSheet } from '@/components/print-sheet';
import { formatQuantity } from '@/lib/format';

export default function PickList({
    trip,
    lines,
}: {
    trip: PrintTrip;
    lines: { sku: string; name: string; unit: string; quantity: number }[];
}) {
    return (
        <PrintSheet title="Pick list" trip={trip}>
            <table className="w-full border-collapse">
                <thead>
                    <tr className="border-b border-black text-left">
                        <th className="w-8 py-1.5 pr-2">✓</th>
                        <th className="py-1.5 pr-2">SKU</th>
                        <th className="py-1.5 pr-2">Product</th>
                        <th className="py-1.5 text-right">Quantity</th>
                    </tr>
                </thead>
                <tbody>
                    {lines.map((line) => (
                        <tr
                            key={line.sku}
                            className="border-b border-slate-300"
                        >
                            <td className="py-1.5 pr-2">☐</td>
                            <td className="py-1.5 pr-2 font-mono text-xs">
                                {line.sku}
                            </td>
                            <td className="py-1.5 pr-2">{line.name}</td>
                            <td className="py-1.5 text-right font-semibold tabular-nums">
                                {formatQuantity(line.quantity)} {line.unit}
                            </td>
                        </tr>
                    ))}
                    {lines.length === 0 && (
                        <tr>
                            <td
                                colSpan={4}
                                className="py-4 text-center text-slate-500"
                            >
                                No deliveries on this trip.
                            </td>
                        </tr>
                    )}
                </tbody>
            </table>
            <p className="mt-2 text-xs text-slate-600">
                Quantities are in base units, totalled across all deliveries on
                the trip.
            </p>
        </PrintSheet>
    );
}
