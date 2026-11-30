import { router } from '@inertiajs/react';
import { Download } from 'lucide-react';
import { Input, Select } from '@/components/ui/input';
import { buttonClasses } from '@/components/ui/button';
import { cn } from '@/lib/utils';

export type ReportControl = {
    name: string;
    type: 'period' | 'date' | 'select';
    label: string;
    options?: { value: string; label: string }[];
    empty?: string;
};

function iso(date: Date): string {
    const offset = date.getTimezoneOffset() * 60000;

    return new Date(date.getTime() - offset).toISOString().slice(0, 10);
}

function presets(): { label: string; from: string; to: string }[] {
    const today = new Date();
    const year = today.getFullYear();
    const month = today.getMonth();
    const weekStart = new Date(today);
    weekStart.setDate(today.getDate() - ((today.getDay() + 6) % 7));

    return [
        { label: 'Today', from: iso(today), to: iso(today) },
        { label: 'This week', from: iso(weekStart), to: iso(today) },
        {
            label: 'This month',
            from: iso(new Date(year, month, 1)),
            to: iso(today),
        },
        {
            label: 'Last month',
            from: iso(new Date(year, month - 1, 1)),
            to: iso(new Date(year, month, 0)),
        },
        { label: 'This year', from: iso(new Date(year, 0, 1)), to: iso(today) },
    ];
}

/**
 * One row of filters above a report. Changing any filter reloads the report with the new query string.
 */
export function ReportFilters({
    url,
    controls,
    values,
}: {
    url: string;
    controls: ReportControl[];
    values: Record<string, string>;
}) {
    function apply(changes: Record<string, string>) {
        const query = Object.fromEntries(
            Object.entries({ ...values, ...changes }).filter(
                ([, value]) => value !== '',
            ),
        );
        router.get(url, query, {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });
    }

    const exportQuery = new URLSearchParams(
        Object.fromEntries(
            Object.entries({ ...values, export: 'csv' }).filter(
                ([, value]) => value !== '',
            ),
        ),
    ).toString();

    return (
        <div className="flex flex-wrap items-end gap-3 print:hidden">
            {controls.map((control) => {
                if (control.type === 'period') {
                    return (
                        <div
                            key={control.name}
                            className="flex flex-wrap items-end gap-2"
                        >
                            <label className="flex flex-col gap-1 text-xs font-medium text-slate-600">
                                From
                                <Input
                                    type="date"
                                    className="h-9 w-40"
                                    value={values.from ?? ''}
                                    onChange={(e) =>
                                        apply({ from: e.target.value })
                                    }
                                />
                            </label>
                            <label className="flex flex-col gap-1 text-xs font-medium text-slate-600">
                                To
                                <Input
                                    type="date"
                                    className="h-9 w-40"
                                    value={values.to ?? ''}
                                    onChange={(e) =>
                                        apply({ to: e.target.value })
                                    }
                                />
                            </label>
                            <div className="flex flex-wrap gap-1">
                                {presets().map((preset) => (
                                    <button
                                        key={preset.label}
                                        type="button"
                                        onClick={() =>
                                            apply({
                                                from: preset.from,
                                                to: preset.to,
                                            })
                                        }
                                        className={cn(
                                            'h-9 rounded-md px-2.5 text-xs font-medium',
                                            values.from === preset.from &&
                                                values.to === preset.to
                                                ? 'bg-primary text-white'
                                                : 'bg-slate-100 text-slate-600 hover:bg-slate-200',
                                        )}
                                    >
                                        {preset.label}
                                    </button>
                                ))}
                            </div>
                        </div>
                    );
                }

                if (control.type === 'date') {
                    return (
                        <label
                            key={control.name}
                            className="flex flex-col gap-1 text-xs font-medium text-slate-600"
                        >
                            {control.label}
                            <Input
                                type="date"
                                className="h-9 w-44"
                                value={values[control.name] ?? ''}
                                onChange={(e) =>
                                    apply({ [control.name]: e.target.value })
                                }
                            />
                        </label>
                    );
                }

                return (
                    <label
                        key={control.name}
                        className="flex flex-col gap-1 text-xs font-medium text-slate-600"
                    >
                        {control.label}
                        <Select
                            className="h-9 w-48"
                            value={values[control.name] ?? ''}
                            onChange={(e) =>
                                apply({ [control.name]: e.target.value })
                            }
                        >
                            {control.empty && (
                                <option value="">{control.empty}</option>
                            )}
                            {control.options?.map((option) => (
                                <option key={option.value} value={option.value}>
                                    {option.label}
                                </option>
                            ))}
                        </Select>
                    </label>
                );
            })}
            <a
                href={`${url}?${exportQuery}`}
                className={cn(buttonClasses('outline', 'sm'), 'ml-auto h-9')}
            >
                <Download />
                Export CSV
            </a>
        </div>
    );
}
