import type { Company } from '@/components/company';
import { CompanyLogo } from '@/components/company';
import { Link, router } from '@inertiajs/react';
import { Printer } from 'lucide-react';
import { useState } from 'react';
import { PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { Card, CardBody } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Table, TBody, TD, TH, THead, TR } from '@/components/ui/table';
import { formatMoney } from '@/lib/format';
import {
    edit as editCustomer,
    index as customersIndex,
    statement as customerStatement,
} from '@/routes/customers';
import { show as showPurchaseOrder } from '@/routes/purchase-orders';
import { show as showSale } from '@/routes/sales';
import {
    edit as editSupplier,
    index as suppliersIndex,
    statement as supplierStatement,
} from '@/routes/suppliers';

type Party = {
    kind: 'customer' | 'supplier';
    id: number;
    code: string;
    name: string;
    address: string | null;
    phone: string | null;
    payment_terms_days: number;
    credit_limit: string | null;
};

type Line = {
    date: string;
    type: string;
    reference: string;
    description: string;
    link_type: 'sale' | 'purchase_order';
    link_id: number;
    charge: string;
    credit: string;
    balance: string;
};

type Statement = {
    from: string;
    to: string;
    opening_balance: string;
    lines: Line[];
    total_charges: string;
    total_credits: string;
    closing_balance: string;
};

type Aging = {
    current: string;
    days_1_30: string;
    days_31_60: string;
    days_61_90: string;
    over_90: string;
    total: string;
};

function amountOrDash(value: string): string {
    return Number(value) === 0 ? '' : formatMoney(value);
}

export default function StatementShow({
    party,
    statement,
    aging,
    company,
}: {
    party: Party;
    statement: Statement;
    aging: Aging | null;
    company: Company;
}) {
    const [from, setFrom] = useState(statement.from);
    const [to, setTo] = useState(statement.to);
    const isCustomer = party.kind === 'customer';
    const statementUrl = isCustomer
        ? customerStatement.url(party.id)
        : supplierStatement.url(party.id);

    function apply() {
        router.get(
            statementUrl,
            { from, to },
            { preserveState: true, replace: true },
        );
    }

    function linkFor(line: Line): string {
        return line.link_type === 'sale'
            ? showSale.url(line.link_id)
            : showPurchaseOrder.url(line.link_id);
    }

    return (
        <>
            <div className="print:hidden">
                <PageHeader
                    title={`Statement of account — ${party.name}`}
                    description={
                        isCustomer
                            ? 'What the customer owes, with every charge and payment.'
                            : 'What you owe the supplier, with every delivery and payment.'
                    }
                    backHref={
                        isCustomer ? customersIndex.url() : suppliersIndex.url()
                    }
                    actions={
                        <>
                            <Link
                                href={
                                    isCustomer
                                        ? editCustomer.url(party.id)
                                        : editSupplier.url(party.id)
                                }
                                className="text-sm text-primary hover:underline"
                            >
                                {isCustomer
                                    ? 'Customer details'
                                    : 'Supplier details'}
                            </Link>
                            <Button
                                variant="outline"
                                onClick={() => window.print()}
                            >
                                <Printer />
                                Print
                            </Button>
                        </>
                    }
                />
                <Card className="mb-6">
                    <CardBody className="flex flex-wrap items-end gap-3">
                        <label className="flex flex-col gap-1 text-sm font-medium text-slate-700">
                            From
                            <Input
                                type="date"
                                value={from}
                                onChange={(e) => setFrom(e.target.value)}
                            />
                        </label>
                        <label className="flex flex-col gap-1 text-sm font-medium text-slate-700">
                            To
                            <Input
                                type="date"
                                value={to}
                                onChange={(e) => setTo(e.target.value)}
                            />
                        </label>
                        <Button onClick={apply}>Show</Button>
                    </CardBody>
                </Card>
            </div>

            <div className="rounded-xl border border-slate-200 bg-white p-6 shadow-sm print:border-0 print:p-0 print:shadow-none">
                <div className="mb-6 flex flex-col justify-between gap-4 sm:flex-row">
                    <div>
                        <CompanyLogo company={company} className="mb-2" />
                        <p className="text-lg font-bold">{company.name}</p>
                        {company.address && (
                            <p className="text-sm text-slate-500">
                                {company.address}
                            </p>
                        )}
                        <p className="text-sm font-semibold tracking-wide text-slate-500 uppercase">
                            Statement of account
                        </p>
                        <p className="text-sm text-slate-500">
                            {statement.from} to {statement.to}
                        </p>
                    </div>
                    <div className="text-sm sm:text-right">
                        <p className="font-semibold">{party.name}</p>
                        <p className="text-slate-500">{party.code}</p>
                        {party.address && (
                            <p className="text-slate-500">{party.address}</p>
                        )}
                        {party.phone && (
                            <p className="text-slate-500">{party.phone}</p>
                        )}
                        <p className="text-slate-500">
                            {party.payment_terms_days > 0
                                ? `${party.payment_terms_days}-day terms`
                                : 'Cash terms'}
                        </p>
                    </div>
                </div>

                <Table>
                    <THead>
                        <tr>
                            <TH>Date</TH>
                            <TH>Type</TH>
                            <TH>Reference</TH>
                            <TH>Details</TH>
                            <TH className="text-right">
                                {isCustomer ? 'Charges' : 'Deliveries'}
                            </TH>
                            <TH className="text-right">
                                {isCustomer ? 'Payments / credits' : 'Payments'}
                            </TH>
                            <TH className="text-right">Balance</TH>
                        </tr>
                    </THead>
                    <TBody>
                        <TR>
                            <TD className="whitespace-nowrap">
                                {statement.from}
                            </TD>
                            <TD colSpan={5} className="font-medium">
                                Balance brought forward
                            </TD>
                            <TD className="text-right font-medium tabular-nums">
                                {formatMoney(statement.opening_balance)}
                            </TD>
                        </TR>
                        {statement.lines.map((line, index) => (
                            <TR key={index}>
                                <TD className="whitespace-nowrap">
                                    {line.date.slice(0, 10)}
                                </TD>
                                <TD>{line.type}</TD>
                                <TD className="whitespace-nowrap">
                                    <Link
                                        href={linkFor(line)}
                                        className="hover:text-primary print:no-underline"
                                    >
                                        {line.reference}
                                    </Link>
                                </TD>
                                <TD className="text-slate-500">
                                    {line.description}
                                </TD>
                                <TD className="text-right tabular-nums">
                                    {amountOrDash(line.charge)}
                                </TD>
                                <TD className="text-right tabular-nums">
                                    {amountOrDash(line.credit)}
                                </TD>
                                <TD className="text-right font-medium tabular-nums">
                                    {formatMoney(line.balance)}
                                </TD>
                            </TR>
                        ))}
                        <TR className="bg-slate-50 font-semibold">
                            <TD colSpan={4}>Totals for period</TD>
                            <TD className="text-right tabular-nums">
                                {formatMoney(statement.total_charges)}
                            </TD>
                            <TD className="text-right tabular-nums">
                                {formatMoney(statement.total_credits)}
                            </TD>
                            <TD className="text-right tabular-nums">
                                {formatMoney(statement.closing_balance)}
                            </TD>
                        </TR>
                    </TBody>
                </Table>

                <div className="mt-6 flex flex-col justify-between gap-6 sm:flex-row">
                    {aging ? (
                        <div className="overflow-x-auto">
                            <p className="mb-2 text-xs font-semibold tracking-wide text-slate-500 uppercase">
                                Aging of unpaid invoices as of {statement.to}
                            </p>
                            <table className="text-sm">
                                <thead>
                                    <tr className="text-slate-500">
                                        {[
                                            'Current',
                                            '1–30 days',
                                            '31–60 days',
                                            '61–90 days',
                                            'Over 90 days',
                                        ].map((label) => (
                                            <th
                                                key={label}
                                                className="px-3 py-1 text-right font-medium"
                                            >
                                                {label}
                                            </th>
                                        ))}
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr className="tabular-nums">
                                        {[
                                            aging.current,
                                            aging.days_1_30,
                                            aging.days_31_60,
                                            aging.days_61_90,
                                            aging.over_90,
                                        ].map((value, index) => (
                                            <td
                                                key={index}
                                                className={
                                                    index >= 3 &&
                                                    Number(value) > 0
                                                        ? 'px-3 py-1 text-right font-semibold text-red-600'
                                                        : 'px-3 py-1 text-right'
                                                }
                                            >
                                                {formatMoney(value)}
                                            </td>
                                        ))}
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    ) : (
                        <div />
                    )}
                    <div className="rounded-lg bg-slate-50 px-5 py-3 text-right">
                        <p className="text-sm text-slate-500">
                            {Number(statement.closing_balance) < 0
                                ? 'Credit balance'
                                : 'Amount due'}
                        </p>
                        <p className="text-2xl font-bold tabular-nums">
                            {formatMoney(
                                Math.abs(Number(statement.closing_balance)),
                            )}
                        </p>
                    </div>
                </div>
            </div>
        </>
    );
}
