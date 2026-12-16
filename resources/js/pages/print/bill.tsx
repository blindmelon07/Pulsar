import type { Company } from '@/components/company';
import { CompanyLogo } from '@/components/company';
import { ReceiptPaper } from '@/components/receipt-paper';
import { formatDateTime, formatMoney, formatQuantity } from '@/lib/format';
import type { DiningOrder } from '@/types/dining';

/**
 * The bill handed to guests before they pay: only what is still unpaid.
 */
export default function Bill({
    order,
    company,
}: {
    order: DiningOrder;
    company: Company;
}) {
    const items = order.items.filter(
        (item) => !item.paid && item.status !== 'cancelled',
    );

    return (
        <ReceiptPaper title={`Bill ${order.number}`}>
            <div className="mx-auto w-[80mm] bg-white p-4 font-mono text-[11px] leading-snug text-black shadow print:shadow-none">
                <div className="text-center">
                    <CompanyLogo
                        company={company}
                        className="mx-auto mb-1 h-10 grayscale"
                    />
                    <p className="text-sm font-bold">{company.name}</p>
                    {company.address && <p>{company.address}</p>}
                    <p className="mt-1 font-bold">BILL</p>
                    <p className="text-sm font-bold">{order.title}</p>
                    <p>
                        {order.number} · {formatDateTime(order.opened_at)}
                    </p>
                    <p>Served by {order.server}</p>
                </div>
                <div className="my-2 border-t border-dashed border-black" />
                {items.map((item) => (
                    <div key={item.id} className="mb-1">
                        <p>{item.name}</p>
                        {item.modifiers.length > 0 && (
                            <p className="pl-2">{item.modifiers.join(', ')}</p>
                        )}
                        <div className="flex justify-between">
                            <span>
                                {formatQuantity(item.quantity)}
                                {item.unit_name && ` ${item.unit_name}`} ×{' '}
                                {formatMoney(item.unit_price)}
                            </span>
                            <span>{formatMoney(item.total)}</span>
                        </div>
                    </div>
                ))}
                <div className="my-2 border-t border-dashed border-black" />
                <div className="flex justify-between">
                    <span>Subtotal</span>
                    <span>{formatMoney(order.subtotal)}</span>
                </div>
                {Number(order.service_charge) > 0 && (
                    <div className="flex justify-between">
                        <span>
                            Service charge ({order.service_charge_percent}%)
                        </span>
                        <span>{formatMoney(order.service_charge)}</span>
                    </div>
                )}
                <div className="flex justify-between text-sm font-bold">
                    <span>TOTAL</span>
                    <span>{formatMoney(order.total)}</span>
                </div>
                <div className="my-2 border-t border-dashed border-black" />
                <p className="text-center">
                    This is not a receipt. Please ask for your sales invoice
                    after paying.
                </p>
            </div>
        </ReceiptPaper>
    );
}
