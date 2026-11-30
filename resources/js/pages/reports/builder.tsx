import { router } from '@inertiajs/react';
import { Download, Play } from 'lucide-react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import { PageHeader } from '@/components/page-header';
import type { ReportData } from '@/pages/reports/show';
import { ReportTable } from '@/components/reports/report-table';
import { Button, buttonClasses } from '@/components/ui/button';
import { Card, CardBody, CardHeader } from '@/components/ui/card';
import { Input, Select } from '@/components/ui/input';
import { cn } from '@/lib/utils';
import { builder, index as reportsIndex } from '@/routes/reports';

type Option = { key: string; label: string };
type Dataset = {
    key: string;
    label: string;
    description: string;
    dimensions: Option[];
    measures: Option[];
};

type Props = {
    catalogue: Dataset[];
    selection: {
        dataset: string | null;
        dimensions: string[];
        measures: string[];
    };
    filters: { from: string; to: string };
    result: ReportData | null;
};

export default function ReportBuilder({
    catalogue,
    selection,
    filters,
    result,
}: Props) {
    const [datasetKey, setDatasetKey] = useState(
        selection.dataset ?? catalogue[0]?.key ?? '',
    );
    const [dimensions, setDimensions] = useState<string[]>(
        selection.dimensions.length > 0 ? selection.dimensions : [''],
    );
    const [measures, setMeasures] = useState<string[]>(selection.measures);
    const [period, setPeriod] = useState(filters);
    const dataset = catalogue.find((candidate) => candidate.key === datasetKey);

    function chooseDataset(key: string) {
        setDatasetKey(key);
        setDimensions(['']);
        setMeasures([]);
    }

    function toggleMeasure(key: string) {
        setMeasures((current) =>
            current.includes(key)
                ? current.filter((measure) => measure !== key)
                : [...current, key],
        );
    }

    function query(extra: Record<string, string> = {}) {
        return {
            dataset: datasetKey,
            dimensions: dimensions.filter((dimension) => dimension !== ''),
            measures,
            from: period.from,
            to: period.to,
            ...extra,
        };
    }

    function run(event: FormEvent) {
        event.preventDefault();
        router.get(builder.url(), query(), {
            preserveState: true,
            preserveScroll: true,
        });
    }

    const canRun =
        dataset !== undefined &&
        dimensions.some((dimension) => dimension !== '');

    return (
        <>
            <PageHeader
                title="Report builder"
                description="Group a dataset up to two ways and pick the numbers to total."
                backHref={reportsIndex.url()}
            />

            <div className="flex flex-col gap-6">
                <Card>
                    <form onSubmit={run}>
                        <CardBody className="grid gap-6 lg:grid-cols-[16rem_1fr]">
                            <div className="flex flex-col gap-4">
                                <label className="flex flex-col gap-1 text-sm font-medium text-slate-700">
                                    Dataset
                                    <Select
                                        value={datasetKey}
                                        onChange={(e) =>
                                            chooseDataset(e.target.value)
                                        }
                                    >
                                        {catalogue.map((candidate) => (
                                            <option
                                                key={candidate.key}
                                                value={candidate.key}
                                            >
                                                {candidate.label}
                                            </option>
                                        ))}
                                    </Select>
                                </label>
                                {dataset && (
                                    <p className="text-sm text-slate-500">
                                        {dataset.description}
                                    </p>
                                )}
                                <div className="grid grid-cols-2 gap-2">
                                    <label className="flex flex-col gap-1 text-sm font-medium text-slate-700">
                                        From
                                        <Input
                                            type="date"
                                            value={period.from}
                                            onChange={(e) =>
                                                setPeriod({
                                                    ...period,
                                                    from: e.target.value,
                                                })
                                            }
                                        />
                                    </label>
                                    <label className="flex flex-col gap-1 text-sm font-medium text-slate-700">
                                        To
                                        <Input
                                            type="date"
                                            value={period.to}
                                            onChange={(e) =>
                                                setPeriod({
                                                    ...period,
                                                    to: e.target.value,
                                                })
                                            }
                                        />
                                    </label>
                                </div>
                            </div>

                            {dataset && (
                                <div className="flex flex-col gap-4">
                                    <div className="grid gap-3 sm:grid-cols-2">
                                        {[0, 1].map((slot) => (
                                            <label
                                                key={slot}
                                                className="flex flex-col gap-1 text-sm font-medium text-slate-700"
                                            >
                                                {slot === 0
                                                    ? 'Group by'
                                                    : 'Then by (optional)'}
                                                <Select
                                                    value={
                                                        dimensions[slot] ?? ''
                                                    }
                                                    disabled={
                                                        slot === 1 &&
                                                        !dimensions[0]
                                                    }
                                                    onChange={(e) => {
                                                        const next = [
                                                            ...dimensions,
                                                        ];
                                                        next[slot] =
                                                            e.target.value;
                                                        setDimensions(next);
                                                    }}
                                                >
                                                    <option value="">
                                                        {slot === 0
                                                            ? 'Choose…'
                                                            : 'Nothing'}
                                                    </option>
                                                    {dataset.dimensions
                                                        .filter(
                                                            (dimension) =>
                                                                dimension.key !==
                                                                dimensions[
                                                                    slot === 0
                                                                        ? 1
                                                                        : 0
                                                                ],
                                                        )
                                                        .map((dimension) => (
                                                            <option
                                                                key={
                                                                    dimension.key
                                                                }
                                                                value={
                                                                    dimension.key
                                                                }
                                                            >
                                                                {
                                                                    dimension.label
                                                                }
                                                            </option>
                                                        ))}
                                                </Select>
                                            </label>
                                        ))}
                                    </div>

                                    <fieldset>
                                        <legend className="mb-2 text-sm font-medium text-slate-700">
                                            Numbers
                                        </legend>
                                        <div className="flex flex-wrap gap-2">
                                            {dataset.measures.map((measure) => (
                                                <label
                                                    key={measure.key}
                                                    className={cn(
                                                        'flex cursor-pointer items-center gap-2 rounded-lg border px-3 py-2 text-sm',
                                                        measures.includes(
                                                            measure.key,
                                                        )
                                                            ? 'border-primary bg-primary-soft text-slate-900'
                                                            : 'border-slate-200 text-slate-600 hover:border-slate-300',
                                                    )}
                                                >
                                                    <input
                                                        type="checkbox"
                                                        className="size-4 accent-primary"
                                                        checked={measures.includes(
                                                            measure.key,
                                                        )}
                                                        onChange={() =>
                                                            toggleMeasure(
                                                                measure.key,
                                                            )
                                                        }
                                                    />
                                                    {measure.label}
                                                </label>
                                            ))}
                                        </div>
                                        {measures.length === 0 && (
                                            <p className="mt-2 text-xs text-slate-500">
                                                None picked: the first number is
                                                used.
                                            </p>
                                        )}
                                    </fieldset>

                                    <div className="flex flex-wrap gap-2">
                                        <Button
                                            type="submit"
                                            disabled={!canRun}
                                        >
                                            <Play />
                                            Run report
                                        </Button>
                                        {result && (
                                            <a
                                                href={builder.url({
                                                    query: query({
                                                        export: 'csv',
                                                    }),
                                                })}
                                                className={buttonClasses(
                                                    'outline',
                                                )}
                                            >
                                                <Download />
                                                Export CSV
                                            </a>
                                        )}
                                    </div>
                                </div>
                            )}
                        </CardBody>
                    </form>
                </Card>

                {result ? (
                    result.tables.map((table, index) => (
                        <Card key={index} className="overflow-hidden">
                            <CardHeader
                                title={result.title}
                                description={`${table.rows.length} row${table.rows.length === 1 ? '' : 's'}`}
                            />
                            <ReportTable table={table} />
                        </Card>
                    ))
                ) : (
                    <p className="text-center text-sm text-slate-500">
                        Choose a grouping and run the report.
                    </p>
                )}
            </div>
        </>
    );
}
