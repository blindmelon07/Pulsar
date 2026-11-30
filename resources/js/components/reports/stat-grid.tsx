import { Card } from '@/components/ui/card';
import type { ValueType } from '@/lib/report-format';
import { formatValue } from '@/lib/report-format';

export type ReportStat = {
    label: string;
    value: string | number | null;
    type: ValueType;
    hint?: string | null;
};

/**
 * Headline numbers above a report: label, big value, optional hint underneath.
 */
export function StatGrid({ stats }: { stats: ReportStat[] }) {
    if (stats.length === 0) {
        return null;
    }

    return (
        <div className="grid grid-cols-2 gap-4 lg:grid-cols-4">
            {stats.map((stat) => (
                <Card key={stat.label} className="p-4">
                    <p className="text-sm text-slate-500">{stat.label}</p>
                    <p className="mt-1 text-xl font-semibold text-slate-900 tabular-nums">
                        {formatValue(stat.value, stat.type)}
                    </p>
                    {stat.hint && (
                        <p className="mt-0.5 text-xs text-slate-500">
                            {stat.hint}
                        </p>
                    )}
                </Card>
            ))}
        </div>
    );
}
