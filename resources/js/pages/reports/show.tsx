import { usePage } from '@inertiajs/react';
import type { ChartData } from '@/components/charts/chart';
import { Chart } from '@/components/charts/chart';
import { PageHeader } from '@/components/page-header';
import type { ReportControl } from '@/components/reports/report-filters';
import { ReportFilters } from '@/components/reports/report-filters';
import type { ReportTableData } from '@/components/reports/report-table';
import { ReportTable } from '@/components/reports/report-table';
import type { ReportStat } from '@/components/reports/stat-grid';
import { StatGrid } from '@/components/reports/stat-grid';
import { Card, CardBody, CardHeader } from '@/components/ui/card';
import { index as reportsIndex } from '@/routes/reports';

export type ReportData = {
    title: string;
    description: string;
    summary: ReportStat[];
    chart: ChartData | null;
    tables: ReportTableData[];
};

type Props = {
    report: ReportData;
    controls: ReportControl[];
    values: Record<string, string>;
};

export default function ReportShow({ report, controls, values }: Props) {
    const url = usePage().url.split('?')[0];

    return (
        <>
            <PageHeader
                title={report.title}
                description={report.description}
                backHref={reportsIndex.url()}
            />

            <div className="flex flex-col gap-6">
                <ReportFilters url={url} controls={controls} values={values} />

                <StatGrid stats={report.summary} />

                {report.chart && (
                    <Card>
                        <CardHeader title={report.chart.series.join(' and ')} />
                        <CardBody>
                            <Chart data={report.chart} />
                        </CardBody>
                    </Card>
                )}

                {report.tables.map((table, index) => (
                    <Card
                        key={`${table.title ?? 'table'}-${index}`}
                        className="overflow-hidden"
                    >
                        {table.title && <CardHeader title={table.title} />}
                        <ReportTable table={table} />
                    </Card>
                ))}
            </div>
        </>
    );
}
