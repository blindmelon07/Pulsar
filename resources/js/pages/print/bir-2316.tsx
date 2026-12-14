import { Head } from '@inertiajs/react';
import { Printer } from 'lucide-react';
import type { ReactNode } from 'react';
import { formatMoney } from '@/lib/format';

type Company = {
    name: string;
    tin: string | null;
    rdo: string | null;
    address: string | null;
    zip: string | null;
    signatory_name: string | null;
    signatory_title: string | null;
};

type Compensation = {
    employee_id: number;
    name: string;
    last_name: string;
    first_name: string;
    tin: string | null;
    address: string | null;
    period_from: string;
    period_to: string;
    gross: string;
    thirteenth_month_non_taxable: string;
    de_minimis: string;
    contributions: string;
    non_taxable_total: string;
    basic_salary: string;
    overtime_holiday_pay: string;
    commission: string;
    thirteenth_month_taxable: string;
    other_taxable: string;
    taxable_total: string;
    tax_due: string;
    tax_withheld: string;
    difference: string;
};

function Box({
    label,
    children,
    className = '',
}: {
    label: string;
    children: ReactNode;
    className?: string;
}) {
    return (
        <div className={`border border-black px-2 py-1 ${className}`}>
            <p className="text-[9px] uppercase">{label}</p>
            <p className="min-h-4 text-xs font-semibold">{children}</p>
        </div>
    );
}

function Amount({
    label,
    value,
    strong = false,
}: {
    label: string;
    value: string;
    strong?: boolean;
}) {
    return (
        <div
            className={`flex items-center justify-between gap-2 border-b border-black/30 py-0.5 text-xs ${strong ? 'font-bold' : ''}`}
        >
            <span>{label}</span>
            <span className="tabular-nums">{formatMoney(value)}</span>
        </div>
    );
}

function Section({ title, children }: { title: string; children: ReactNode }) {
    return (
        <div>
            <p className="mb-1 bg-black px-2 py-0.5 text-[10px] font-bold text-white uppercase">
                {title}
            </p>
            {children}
        </div>
    );
}

/**
 * BIR Form 2316 figures, one A4 page per employee, grouped like the form's parts so they can be transcribed
 * to the official form.
 */
export default function PrintBir2316({
    year,
    employees,
    company,
}: {
    year: number;
    employees: Compensation[];
    company: Company;
}) {
    return (
        <div className="min-h-screen bg-slate-100 py-6 print:bg-white print:py-0">
            <Head title={`BIR 2316 ${year}`} />
            <style>
                {'@media print { @page { size: A4; margin: 10mm; } }'}
            </style>
            <div className="mx-auto grid max-w-3xl gap-6 print:max-w-none print:gap-0">
                {employees.length === 0 && (
                    <p className="text-center text-sm text-slate-500">
                        No compensation paid in {year}.
                    </p>
                )}
                {employees.map((row) => (
                    <div
                        key={row.employee_id}
                        className="grid gap-3 bg-white p-8 text-black shadow print:break-after-page print:p-0 print:shadow-none"
                    >
                        <div className="flex items-end justify-between border-b-2 border-black pb-2">
                            <div>
                                <p className="text-[10px]">BIR Form No. 2316</p>
                                <p className="text-base font-bold">
                                    Certificate of Compensation Payment / Tax
                                    Withheld
                                </p>
                                <p className="text-[10px]">
                                    For compensation payment with or without tax
                                    withheld
                                </p>
                            </div>
                            <div className="flex gap-2">
                                <Box label="For the year">{year}</Box>
                                <Box label="For the period">
                                    {row.period_from.slice(5)} –{' '}
                                    {row.period_to.slice(5)}
                                </Box>
                            </div>
                        </div>

                        <Section title="Part I · Employee information">
                            <div className="grid grid-cols-3 gap-1">
                                <Box label="TIN">{row.tin}</Box>
                                <Box
                                    label="Employee's name (last, first)"
                                    className="col-span-2"
                                >
                                    {row.last_name}, {row.first_name}
                                </Box>
                                <Box
                                    label="Registered address"
                                    className="col-span-3"
                                >
                                    {row.address}
                                </Box>
                            </div>
                        </Section>

                        <Section title="Part II · Employer information (present)">
                            <div className="grid grid-cols-3 gap-1">
                                <Box label="TIN">{company.tin}</Box>
                                <Box
                                    label="Employer's name"
                                    className="col-span-2"
                                >
                                    {company.name}
                                </Box>
                                <Box
                                    label="Registered address"
                                    className="col-span-2"
                                >
                                    {company.address}
                                </Box>
                                <Box label="ZIP code">{company.zip}</Box>
                            </div>
                        </Section>

                        <div className="grid grid-cols-2 gap-4">
                            <Section title="Part IV-A · Summary">
                                <Amount
                                    label="Gross compensation income"
                                    value={row.gross}
                                />
                                <Amount
                                    label="Less: non-taxable / exempt"
                                    value={row.non_taxable_total}
                                />
                                <Amount
                                    label="Taxable compensation, present employer"
                                    value={row.taxable_total}
                                />
                                <Amount
                                    label="Gross taxable compensation"
                                    value={row.taxable_total}
                                />
                                <Amount
                                    label="Tax due"
                                    value={row.tax_due}
                                    strong
                                />
                                <Amount
                                    label="Taxes withheld, present employer"
                                    value={row.tax_withheld}
                                />
                                <Amount
                                    label="Total taxes withheld"
                                    value={row.tax_withheld}
                                    strong
                                />
                            </Section>

                            <div className="grid content-start gap-3">
                                <Section title="Part IV-B · Non-taxable / exempt">
                                    <Amount
                                        label="13th month pay and other benefits"
                                        value={row.thirteenth_month_non_taxable}
                                    />
                                    <Amount
                                        label="De minimis benefits"
                                        value={row.de_minimis}
                                    />
                                    <Amount
                                        label="SSS, PHIC, Pag-IBIG (employee share)"
                                        value={row.contributions}
                                    />
                                    <Amount
                                        label="Total non-taxable / exempt"
                                        value={row.non_taxable_total}
                                        strong
                                    />
                                </Section>
                                <Section title="Part IV-B · Taxable compensation">
                                    <Amount
                                        label="Basic salary"
                                        value={row.basic_salary}
                                    />
                                    <Amount
                                        label="Commission"
                                        value={row.commission}
                                    />
                                    <Amount
                                        label="Taxable 13th month and other benefits"
                                        value={row.thirteenth_month_taxable}
                                    />
                                    <Amount
                                        label="Overtime, holiday and rest-day pay"
                                        value={row.overtime_holiday_pay}
                                    />
                                    <Amount
                                        label="Others"
                                        value={row.other_taxable}
                                    />
                                    <Amount
                                        label="Total taxable compensation"
                                        value={row.taxable_total}
                                        strong
                                    />
                                </Section>
                            </div>
                        </div>

                        <p className="text-[10px] leading-snug">
                            We declare under the penalties of perjury that this
                            certificate has been made in good faith, verified by
                            us, and to the best of our knowledge and belief, is
                            true and correct pursuant to the provisions of the
                            National Internal Revenue Code, as amended, and the
                            regulations issued under authority thereof.
                        </p>
                        <div className="mt-8 grid grid-cols-2 gap-10 text-center text-[10px]">
                            <div className="border-t border-black pt-1">
                                <p className="text-xs font-semibold">
                                    {company.signatory_name ?? ' '}
                                </p>
                                Present employer / authorized agent (
                                {company.signatory_title ??
                                    'signature over printed name'}
                                )
                            </div>
                            <div className="border-t border-black pt-1">
                                <p className="text-xs font-semibold">
                                    {row.name}
                                </p>
                                Employee signature over printed name
                            </div>
                        </div>
                        <p className="text-[9px] text-black/60">
                            Computer-generated from payroll records. Transcribe
                            to the official BIR Form 2316 or check that this
                            layout is acceptable to your RDO before filing.
                        </p>
                    </div>
                ))}
            </div>
            <div className="mt-4 text-center print:hidden">
                <button
                    type="button"
                    onClick={() => window.print()}
                    className="inline-flex items-center gap-2 rounded-lg bg-primary px-4 py-2 text-sm font-medium text-white"
                >
                    <Printer className="size-4" />
                    Print
                </button>
            </div>
        </div>
    );
}
