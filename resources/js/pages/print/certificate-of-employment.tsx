import type { Company } from '@/components/company';
import { CompanyLogo } from '@/components/company';
import { Head } from '@inertiajs/react';
import { Printer } from 'lucide-react';
import { formatMoney } from '@/lib/format';

type Employee = {
    name: string;
    last_name: string;
    position: string | null;
    department: string | null;
    employment_type: string;
    hired_on: string;
    separated_on: string | null;
    pay_basis: string;
    rate: string;
};

function longDate(value: string): string {
    return new Date(`${value}T00:00:00`).toLocaleDateString('en-PH', {
        year: 'numeric',
        month: 'long',
        day: 'numeric',
    });
}

function ordinalDay(value: string): string {
    const day = new Date(`${value}T00:00:00`).getDate();
    const suffix =
        day % 10 === 1 && day !== 11
            ? 'st'
            : day % 10 === 2 && day !== 12
              ? 'nd'
              : day % 10 === 3 && day !== 13
                ? 'rd'
                : 'th';

    return `${day}${suffix}`;
}

/**
 * Certificate of employment on company letterhead, for one employee.
 */
export default function PrintCertificateOfEmployment({
    company,
    employee,
    purpose,
    show_compensation: showCompensation,
    issued_on: issuedOn,
}: {
    company: Company;
    employee: Employee;
    purpose: string | null;
    show_compensation: boolean;
    issued_on: string;
}) {
    const issued = new Date(`${issuedOn}T00:00:00`);
    const role = [employee.position, employee.department]
        .filter(Boolean)
        .join(', ');

    return (
        <div className="min-h-screen bg-slate-100 py-6 print:bg-white print:py-0">
            <Head title={`Certificate of employment · ${employee.name}`} />
            <style>
                {'@media print { @page { size: A4; margin: 20mm; } }'}
            </style>
            <div className="mx-auto flex min-h-[1000px] max-w-3xl flex-col bg-white p-14 text-black shadow print:min-h-0 print:max-w-none print:p-0 print:shadow-none">
                <header className="border-b-2 border-black pb-3 text-center">
                    <CompanyLogo
                        company={company}
                        className="mx-auto mb-2 h-16"
                    />
                    <p className="text-xl font-bold uppercase">
                        {company.name}
                    </p>
                    {company.address && (
                        <p className="text-sm">{company.address}</p>
                    )}
                    <p className="text-xs">
                        {[
                            company.phone,
                            company.email,
                            company.tin && `TIN ${company.tin}`,
                        ]
                            .filter(Boolean)
                            .join(' · ')}
                    </p>
                </header>

                <h1 className="mt-14 text-center text-2xl font-bold tracking-widest uppercase">
                    Certificate of Employment
                </h1>

                <div className="mt-12 space-y-6 text-justify text-[15px] leading-8">
                    <p>To whom it may concern:</p>
                    <p>
                        This is to certify that{' '}
                        <strong>{employee.name.toUpperCase()}</strong>{' '}
                        {employee.separated_on ? 'was' : 'has been'} employed by{' '}
                        <strong>{company.name}</strong>
                        {role && (
                            <>
                                {' '}
                                as <strong>{role}</strong>
                            </>
                        )}{' '}
                        ({employee.employment_type.toLowerCase()}){' '}
                        {employee.separated_on ? (
                            <>
                                from{' '}
                                <strong>{longDate(employee.hired_on)}</strong>{' '}
                                to{' '}
                                <strong>
                                    {longDate(employee.separated_on)}
                                </strong>
                                .
                            </>
                        ) : (
                            <>
                                from{' '}
                                <strong>{longDate(employee.hired_on)}</strong>{' '}
                                up to the present.
                            </>
                        )}
                    </p>
                    {showCompensation && (
                        <p>
                            The employee&apos;s
                            {employee.separated_on ? '' : ' present'} basic
                            compensation {employee.separated_on ? 'was' : 'is'}{' '}
                            <strong>{formatMoney(employee.rate)}</strong>{' '}
                            {employee.pay_basis === 'daily'
                                ? 'per day'
                                : 'per month'}
                            .
                        </p>
                    )}
                    <p>
                        This certification is issued upon the request of the
                        above-named employee
                        {purpose ? (
                            <>
                                {' '}
                                for <strong>{purpose}</strong>
                            </>
                        ) : (
                            ' for whatever legal purpose it may serve'
                        )}
                        .
                    </p>
                    <p>
                        Issued this {ordinalDay(issuedOn)} day of{' '}
                        {issued.toLocaleDateString('en-PH', { month: 'long' })}{' '}
                        {issued.getFullYear()}
                        {company.address && ` at ${company.address}`}.
                    </p>
                </div>

                <div className="mt-24 w-72">
                    <div className="border-t border-black pt-1">
                        <p className="font-bold uppercase">
                            {company.signatory_name ?? ' '}
                        </p>
                        <p className="text-sm">
                            {company.signatory_title ?? 'Authorized signatory'}
                        </p>
                    </div>
                </div>

                <p className="mt-auto pt-12 text-[10px] text-black/50">
                    Not valid without signature
                    {company.name ? ` and the seal of ${company.name}` : ''}.
                </p>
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
