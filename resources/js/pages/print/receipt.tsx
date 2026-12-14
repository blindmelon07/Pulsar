import type { Company } from '@/components/company';
import { CompanyLogo } from '@/components/company';
import { Head } from '@inertiajs/react';
import { Printer } from 'lucide-react';
import { useEffect } from 'react';
import { formatDateTime, formatMoney, formatQuantity } from '@/lib/format';

type ReceiptSale = {
    number: string;
    sold_at: string;
    status: string;
    customer: {
        name: string;
        address: string | null;
        tin: string | null;
    } | null;
    cashier: string;
    reference_number: string | null;
    subtotal: string;
    discount_total: string;
    delivery_fee: string;
    surcharge: string;
    total: string;
    withholding_tax: string;
    amount_due: string;
    cash_tendered: string | null;
    change_given: string;
    balance: string;
    due_date: string | null;
};

type ReceiptItem = {
    name: string;
    unit_name: string;
    quantity: number;
    unit_price: string;
    discount_amount: string;
    line_total: string;
};

function Row({
    label,
    value,
    negative = false,
    bold = false,
}: {
    label: string;
    value: string | null;
    negative?: boolean;
    bold?: boolean;
}) {
    if (!bold && Number(value ?? 0) === 0) {
        return null;
    }

    return (
        <div
            className={
                bold ? 'flex justify-between font-bold' : 'flex justify-between'
            }
        >
            <span>{label}</span>
            <span>
                {negative ? '-' : ''}
                {formatMoney(value)}
            </span>
        </div>
    );
}

/**
 * 80mm thermal-printer receipt. Opens the print dialog automatically.
 */
export default function Receipt({
    sale,
    items,
    payments,
    company,
}: {
    sale: ReceiptSale;
    items: ReceiptItem[];
    payments: { method: string; amount: string; reference: string | null }[];
    company: Company;
}) {
    useEffect(() => {
        const timer = setTimeout(() => window.print(), 400);

        return () => clearTimeout(timer);
    }, []);

    return (
        <div className="min-h-screen bg-slate-100 py-6 print:bg-white print:py-0">
            <Head title={`Receipt ${sale.number}`} />
            <style>
                {'@media print { @page { size: 80mm auto; margin: 4mm; } }'}
            </style>
            <div className="mx-auto w-[80mm] bg-white p-4 font-mono text-[11px] leading-snug text-black shadow print:shadow-none">
                <div className="text-center">
                    <CompanyLogo
                        company={company}
                        className="mx-auto mb-1 h-10 grayscale"
                    />
                    <p className="text-sm font-bold">{company.name}</p>
                    {company.address && <p>{company.address}</p>}
                    {company.tin && <p>TIN {company.tin}</p>}
                    <p>SALES INVOICE</p>
                    <p className="font-bold">{sale.number}</p>
                    <p>{formatDateTime(sale.sold_at)}</p>
                    {sale.status === 'voided' && (
                        <p className="mt-1 font-bold">*** VOIDED ***</p>
                    )}
                </div>

                <div className="my-2 border-t border-dashed border-black" />
                <p>Cashier: {sale.cashier}</p>
                {sale.customer && (
                    <>
                        <p>Customer: {sale.customer.name}</p>
                        {sale.customer.tin && <p>TIN: {sale.customer.tin}</p>}
                        {sale.customer.address && (
                            <p>{sale.customer.address}</p>
                        )}
                    </>
                )}
                {sale.reference_number && <p>Ref: {sale.reference_number}</p>}
                <div className="my-2 border-t border-dashed border-black" />

                {items.map((item, index) => (
                    <div key={index} className="mb-1">
                        <p>{item.name}</p>
                        <div className="flex justify-between">
                            <span>
                                {formatQuantity(item.quantity)} {item.unit_name}{' '}
                                × {formatMoney(item.unit_price)}
                            </span>
                            <span>{formatMoney(item.line_total)}</span>
                        </div>
                        {Number(item.discount_amount) > 0 && (
                            <p className="pl-2">
                                less {formatMoney(item.discount_amount)}
                            </p>
                        )}
                    </div>
                ))}

                <div className="my-2 border-t border-dashed border-black" />
                <Row label="Subtotal" value={sale.subtotal} />
                <Row label="Discount" value={sale.discount_total} negative />
                <Row label="Delivery" value={sale.delivery_fee} />
                <Row label="Surcharge" value={sale.surcharge} />
                <Row label="TOTAL" value={sale.total} bold />
                <Row
                    label="Withholding tax"
                    value={sale.withholding_tax}
                    negative
                />
                {Number(sale.withholding_tax) > 0 && (
                    <Row label="AMOUNT DUE" value={sale.amount_due} bold />
                )}

                <div className="my-2 border-t border-dashed border-black" />
                {payments.map((payment, index) => (
                    <div key={index} className="flex justify-between">
                        <span>
                            {payment.method}
                            {payment.reference ? ` (${payment.reference})` : ''}
                        </span>
                        <span>{formatMoney(payment.amount)}</span>
                    </div>
                ))}
                {sale.cash_tendered && (
                    <Row label="Cash tendered" value={sale.cash_tendered} />
                )}
                <Row label="Change" value={sale.change_given} />
                {Number(sale.balance) > 0 && (
                    <>
                        <Row
                            label="BALANCE (charged)"
                            value={sale.balance}
                            bold
                        />
                        {sale.due_date && <p>Due date: {sale.due_date}</p>}
                    </>
                )}

                <div className="my-2 border-t border-dashed border-black" />
                <p className="text-center">Thank you!</p>
            </div>
            <div className="mt-4 text-center print:hidden">
                <button
                    type="button"
                    onClick={() => window.print()}
                    className="inline-flex items-center gap-2 rounded-lg bg-primary px-4 py-2 text-sm font-medium text-white"
                >
                    <Printer className="size-4" />
                    Print again
                </button>
            </div>
        </div>
    );
}
