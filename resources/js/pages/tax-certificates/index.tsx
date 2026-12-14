import { router } from '@inertiajs/react';
import { Download, FileText, Printer } from 'lucide-react';
import { EmptyState } from '@/components/empty-state';
import { PageHeader } from '@/components/page-header';
import { Badge } from '@/components/ui/badge';
import { buttonClasses } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Table, TBody, TD, TH, THead, TR } from '@/components/ui/table';
import { formatMoney } from '@/lib/format';
import { exportMethod, index, print } from '@/routes/tax-certificates';

type Row = {
    employee_id: number;
    code: string;
    name: string;
    tin: string | null;
    period_from: string;
    period_to: string;
    separated: boolean;
    gross: string;
    non_taxable_total: string;
    taxable_total: string;
    tax_due: string;
    tax_withheld: string;
    difference: string;
};

type Totals = Record<
    | 'gross'
    | 'non_taxable_total'
    | 'taxable_total'
    | 'tax_due'
    | 'tax_withheld'
    | 'difference',
    string
>;

function Difference({ value }: { value: string }) {
    const amount = Number(value);

    if (amount === 0) {
        return <span className="text-slate-400">—</span>;
    }

    return (
        <span className={amount > 0 ? 'text-red-600' : 'text-amber-600'}>
            {amount > 0
                ? `${formatMoney(amount)} due`
                : `${formatMoney(-amount)} refund`}
        </span>
    );
}

export default function TaxCertificatesIndex({
    year,
    employees,
    totals,
    company,
}: {
    year: number;
    employees: Row[];
    totals: Totals;
    company: { tin: string | null; address: string | null };
}) {
    const missingTin = employees.filter((employee) => !employee.tin).length;

    return (
        <>
            <PageHeader
                title="BIR Form 2316"
                description="Compensation paid and tax withheld per employee for the year, from finalized and paid payrolls."
                actions={
                    <>
                        <Input
                            type="number"
                            min={2000}
                            max={2100}
                            className="w-28"
                            value={year}
                            onChange={(e) =>
                                e.target.value.length === 4 &&
                                router.get(
                                    index.url({
                                        query: { year: e.target.value },
                                    }),
                                    {},
                                    { preserveState: true },
                                )
                            }
                        />
                        <a
                            href={exportMethod.url({ query: { year } })}
                            className={buttonClasses('outline')}
                        >
                            <Download />
                            Alphalist CSV
                        </a>
                        <a
                            href={print.url({ query: { year } })}
                            target="_blank"
                            rel="noreferrer"
                            className={buttonClasses()}
                        >
                            <Printer />
                            Print all
                        </a>
                    </>
                }
            />

            {(!company.tin || !company.address || missingTin > 0) && (
                <Card className="mb-6 border-amber-200 bg-amber-50/60 px-4 py-3 text-sm text-amber-900">
                    {!company.tin || !company.address
                        ? 'Set the employer TIN and address (COMPANY_TIN, COMPANY_ADDRESS in .env) before printing. '
                        : ''}
                    {missingTin > 0 &&
                        `${missingTin} employee${missingTin === 1 ? ' has' : 's have'} no TIN on file.`}
                </Card>
            )}

            <Card>
                {employees.length === 0 ? (
                    <EmptyState
                        icon={FileText}
                        title={`No compensation paid in ${year}`}
                        description="Finalize the year's payrolls to see each employee's 2316 figures."
                    />
                ) : (
                    <Table>
                        <THead>
                            <tr>
                                <TH>Employee</TH>
                                <TH className="text-right">Gross</TH>
                                <TH className="text-right">Non-taxable</TH>
                                <TH className="text-right">Taxable</TH>
                                <TH className="text-right">Tax due</TH>
                                <TH className="text-right">Withheld</TH>
                                <TH className="text-right">Year-end</TH>
                                <TH className="w-12" />
                            </tr>
                        </THead>
                        <TBody>
                            {employees.map((row) => (
                                <TR key={row.employee_id}>
                                    <TD>
                                        <span className="font-medium text-slate-900">
                                            {row.name}
                                        </span>
                                        {row.separated && (
                                            <Badge tone="gray" className="ml-2">
                                                Separated
                                            </Badge>
                                        )}
                                        <p className="text-xs text-slate-500">
                                            {row.code} ·{' '}
                                            {row.tin ? (
                                                `TIN ${row.tin}`
                                            ) : (
                                                <span className="text-amber-600">
                                                    no TIN
                                                </span>
                                            )}{' '}
                                            · {row.period_from} –{' '}
                                            {row.period_to}
                                        </p>
                                    </TD>
                                    <TD className="text-right tabular-nums">
                                        {formatMoney(row.gross)}
                                    </TD>
                                    <TD className="text-right text-slate-500 tabular-nums">
                                        {formatMoney(row.non_taxable_total)}
                                    </TD>
                                    <TD className="text-right tabular-nums">
                                        {formatMoney(row.taxable_total)}
                                    </TD>
                                    <TD className="text-right tabular-nums">
                                        {formatMoney(row.tax_due)}
                                    </TD>
                                    <TD className="text-right tabular-nums">
                                        {formatMoney(row.tax_withheld)}
                                    </TD>
                                    <TD className="text-right text-xs font-medium tabular-nums">
                                        <Difference value={row.difference} />
                                    </TD>
                                    <TD>
                                        <a
                                            href={print.url({
                                                query: {
                                                    year,
                                                    employee: row.employee_id,
                                                },
                                            })}
                                            target="_blank"
                                            rel="noreferrer"
                                            aria-label={`Print 2316 for ${row.name}`}
                                            className={buttonClasses(
                                                'ghost',
                                                'icon',
                                            )}
                                        >
                                            <Printer />
                                        </a>
                                    </TD>
                                </TR>
                            ))}
                        </TBody>
                        <tfoot className="border-t-2 border-slate-200 bg-slate-50/80 font-semibold">
                            <tr>
                                <TD>Total</TD>
                                <TD className="text-right tabular-nums">
                                    {formatMoney(totals.gross)}
                                </TD>
                                <TD className="text-right tabular-nums">
                                    {formatMoney(totals.non_taxable_total)}
                                </TD>
                                <TD className="text-right tabular-nums">
                                    {formatMoney(totals.taxable_total)}
                                </TD>
                                <TD className="text-right tabular-nums">
                                    {formatMoney(totals.tax_due)}
                                </TD>
                                <TD className="text-right tabular-nums">
                                    {formatMoney(totals.tax_withheld)}
                                </TD>
                                <TD className="text-right text-xs tabular-nums">
                                    <Difference value={totals.difference} />
                                </TD>
                                <TD />
                            </tr>
                        </tfoot>
                    </Table>
                )}
            </Card>
            <p className="mt-3 text-xs text-slate-500">
                Year-end shows tax still to withhold (due) or over-withheld
                (refund) when the year's pay is annualized. Settle it on the
                last payroll of the year; separated employees are settled by
                their final pay.
            </p>
        </>
    );
}
