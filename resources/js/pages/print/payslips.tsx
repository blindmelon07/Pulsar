import type { Company } from '@/components/company';
import { CompanyLogo } from '@/components/company';
import { Head } from '@inertiajs/react';
import { Printer } from 'lucide-react';
import type { PayslipData } from '@/components/payroll/payslip-breakdown';
import { PayslipBreakdown } from '@/components/payroll/payslip-breakdown';

type PrintPayslip = PayslipData & {
    tin: string | null;
    sss_number: string | null;
    philhealth_number: string | null;
    pagibig_number: string | null;
};

/**
 * Printable payslips, two to an A4 page.
 */
export default function PrintPayslips({
    company,
    run,
    payslips,
}: {
    company: Company;
    run: {
        number: string;
        period: string;
        pay_date: string;
        status_label: string;
    };
    payslips: PrintPayslip[];
}) {
    return (
        <div className="min-h-screen bg-slate-100 py-6 print:bg-white print:py-0">
            <Head title={`Payslips ${run.number}`} />
            <style>
                {'@media print { @page { size: A4; margin: 10mm; } }'}
            </style>
            <div className="mx-auto grid max-w-3xl gap-6 print:max-w-none print:gap-0">
                {payslips.map((payslip) => (
                    <div
                        key={payslip.id}
                        className="bg-white p-8 text-black shadow print:break-inside-avoid print:border-b print:border-dashed print:border-black print:p-4 print:shadow-none print:[&:nth-child(2n)]:break-after-page"
                    >
                        <div className="mb-4 flex items-start justify-between border-b border-black pb-3 text-sm">
                            <div>
                                <CompanyLogo
                                    company={company}
                                    className="mb-1 h-10"
                                />
                                <p className="text-base font-bold">
                                    {company.name}
                                </p>
                                <p className="font-semibold uppercase">
                                    Payslip
                                </p>
                            </div>
                            <div className="text-right">
                                <p className="font-semibold">
                                    {payslip.employee.name}
                                </p>
                                <p>
                                    {payslip.employee.code}
                                    {payslip.employee.position &&
                                        ` · ${payslip.employee.position}`}
                                </p>
                                <p>
                                    {run.period} · paid {run.pay_date}
                                </p>
                                <p className="text-xs">
                                    {run.number}
                                    {run.status_label === 'Draft' && ' · DRAFT'}
                                </p>
                            </div>
                        </div>
                        <PayslipBreakdown payslip={payslip} />
                        <div className="mt-6 flex items-end justify-between gap-6 text-xs">
                            <p className="opacity-70">
                                {[
                                    payslip.tin && `TIN ${payslip.tin}`,
                                    payslip.sss_number &&
                                        `SSS ${payslip.sss_number}`,
                                    payslip.philhealth_number &&
                                        `PhilHealth ${payslip.philhealth_number}`,
                                    payslip.pagibig_number &&
                                        `Pag-IBIG ${payslip.pagibig_number}`,
                                ]
                                    .filter(Boolean)
                                    .join(' · ')}
                            </p>
                            <div className="w-48 border-t border-black pt-1 text-center">
                                Received by
                            </div>
                        </div>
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
