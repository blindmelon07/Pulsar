import { Link } from '@inertiajs/react';
import type { ChartData } from '@/components/charts/chart';
import { Chart } from '@/components/charts/chart';
import { PageHeader } from '@/components/page-header';
import type { ReportStat } from '@/components/reports/stat-grid';
import { StatGrid } from '@/components/reports/stat-grid';
import { Card, CardBody, CardHeader } from '@/components/ui/card';
import { Table, TBody, TD, TH, THead, TR } from '@/components/ui/table';
import { formatMoney } from '@/lib/format';
import {
    index as reportsIndex,
    profitAndLoss,
    receivables,
    sales,
} from '@/routes/reports';

type Props = {
    kpis: ReportStat[];
    salesTrend: ChartData;
    topProducts: {
        d0: string;
        net_sales: number;
        gross_profit: number;
        margin: number | null;
    }[];
    expenseGroups: { d0: string; amount: number }[];
    aging: { key: string; label: string; amount: number }[];
};

/** A labelled horizontal bar; the track is the share of the largest value. */
function ShareBar({
    label,
    amount,
    max,
}: {
    label: string;
    amount: number;
    max: number;
}) {
    return (
        <div className="flex flex-col gap-1">
            <div className="flex justify-between gap-4 text-sm">
                <span className="truncate text-slate-700">{label}</span>
                <span className="font-medium text-slate-900 tabular-nums">
                    {formatMoney(amount)}
                </span>
            </div>
            <div className="h-2 rounded-full bg-slate-100">
                <div
                    className="h-2 rounded-full bg-[#257de0]"
                    style={{
                        width: `${max > 0 ? Math.max(1, (amount / max) * 100) : 0}%`,
                    }}
                />
            </div>
        </div>
    );
}

export default function FinancialDashboard({
    kpis,
    salesTrend,
    topProducts,
    expenseGroups,
    aging,
}: Props) {
    const expenseMax = Math.max(
        0,
        ...expenseGroups.map((group) => group.amount),
    );
    const agingMax = Math.max(0, ...aging.map((bucket) => bucket.amount));

    return (
        <>
            <PageHeader
                title="Financial dashboard"
                description="Live figures. Month figures run from the 1st to today."
                backHref={reportsIndex.url()}
                actions={
                    <Link
                        href={profitAndLoss.url()}
                        className="text-sm font-medium text-primary hover:underline"
                    >
                        Profit and loss →
                    </Link>
                }
            />

            <div className="flex flex-col gap-6">
                <StatGrid stats={kpis} />

                <Card>
                    <CardHeader
                        title="Net sales, last 30 days"
                        actions={
                            <Link
                                href={sales.url()}
                                className="text-sm font-medium text-primary hover:underline"
                            >
                                Sales report
                            </Link>
                        }
                    />
                    <CardBody>
                        <Chart data={salesTrend} />
                    </CardBody>
                </Card>

                <div className="grid gap-6 lg:grid-cols-2">
                    <Card className="overflow-hidden">
                        <CardHeader title="Most profitable products this month" />
                        {topProducts.length === 0 ? (
                            <p className="p-6 text-center text-sm text-slate-500">
                                No sales yet this month.
                            </p>
                        ) : (
                            <Table>
                                <THead>
                                    <tr>
                                        <TH>Product</TH>
                                        <TH className="text-right">
                                            Net sales
                                        </TH>
                                        <TH className="text-right">
                                            Gross profit
                                        </TH>
                                        <TH className="text-right">Margin</TH>
                                    </tr>
                                </THead>
                                <TBody>
                                    {topProducts.map((product) => (
                                        <TR key={product.d0}>
                                            <TD>{product.d0}</TD>
                                            <TD className="text-right tabular-nums">
                                                {formatMoney(product.net_sales)}
                                            </TD>
                                            <TD className="text-right tabular-nums">
                                                {formatMoney(
                                                    product.gross_profit,
                                                )}
                                            </TD>
                                            <TD className="text-right tabular-nums">
                                                {product.margin === null
                                                    ? '—'
                                                    : `${Number(product.margin).toFixed(1)}%`}
                                            </TD>
                                        </TR>
                                    ))}
                                </TBody>
                            </Table>
                        )}
                    </Card>

                    <div className="flex flex-col gap-6">
                        <Card>
                            <CardHeader
                                title="Receivables by age"
                                actions={
                                    <Link
                                        href={receivables.url()}
                                        className="text-sm font-medium text-primary hover:underline"
                                    >
                                        Aging report
                                    </Link>
                                }
                            />
                            <CardBody className="flex flex-col gap-3">
                                {aging.map((bucket) => (
                                    <ShareBar
                                        key={bucket.key}
                                        label={bucket.label}
                                        amount={bucket.amount}
                                        max={agingMax}
                                    />
                                ))}
                            </CardBody>
                        </Card>

                        <Card>
                            <CardHeader title="Expenses this month" />
                            <CardBody className="flex flex-col gap-3">
                                {expenseGroups.length === 0 ? (
                                    <p className="text-center text-sm text-slate-500">
                                        No expenses recorded this month.
                                    </p>
                                ) : (
                                    expenseGroups.map((group) => (
                                        <ShareBar
                                            key={group.d0}
                                            label={group.d0}
                                            amount={group.amount}
                                            max={expenseMax}
                                        />
                                    ))
                                )}
                            </CardBody>
                        </Card>
                    </div>
                </div>
            </div>
        </>
    );
}
