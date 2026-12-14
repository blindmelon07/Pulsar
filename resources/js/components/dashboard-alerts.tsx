import { Link } from '@inertiajs/react';
import {
    AlertTriangle,
    BellRing,
    CheckCircle2,
    ChevronRight,
    Info,
} from 'lucide-react';
import { Card, CardHeader } from '@/components/ui/card';
import { cn } from '@/lib/utils';

export type DashboardAlert = {
    key: string;
    tone: 'red' | 'amber' | 'blue';
    title: string;
    detail: string;
    count: number;
    href: string;
};

const toneStyles: Record<
    DashboardAlert['tone'],
    { icon: typeof Info; box: string; count: string }
> = {
    red: {
        icon: AlertTriangle,
        box: 'bg-red-50 text-red-600',
        count: 'text-red-700',
    },
    amber: {
        icon: BellRing,
        box: 'bg-amber-50 text-amber-600',
        count: 'text-amber-800',
    },
    blue: { icon: Info, box: 'bg-sky-50 text-sky-600', count: 'text-sky-700' },
};

/**
 * "Needs attention" list on the dashboard. Shows a skeleton while the deferred prop loads.
 */
export function DashboardAlerts({ alerts }: { alerts?: DashboardAlert[] }) {
    return (
        <Card className="mt-6">
            <CardHeader
                title="Needs attention"
                description="Things waiting on you today."
            />
            {alerts === undefined ? (
                <div className="animate-pulse space-y-3 p-5">
                    {Array.from({ length: 3 }).map((_, index) => (
                        <div
                            key={index}
                            className="h-10 rounded-lg bg-slate-100"
                        />
                    ))}
                </div>
            ) : alerts.length === 0 ? (
                <div className="flex items-center gap-3 px-5 py-6 text-sm text-slate-600">
                    <CheckCircle2 className="size-5 text-emerald-600" />
                    All clear. Nothing is waiting on you.
                </div>
            ) : (
                <ul className="divide-y divide-slate-100">
                    {alerts.map((alert) => {
                        const style = toneStyles[alert.tone];

                        return (
                            <li key={alert.key}>
                                <Link
                                    href={alert.href}
                                    className="flex items-center gap-4 px-5 py-3 transition-colors hover:bg-slate-50"
                                >
                                    <div
                                        className={cn(
                                            'rounded-lg p-2',
                                            style.box,
                                        )}
                                    >
                                        <style.icon className="size-4" />
                                    </div>
                                    <span
                                        className={cn(
                                            'w-10 text-right text-lg font-semibold tabular-nums',
                                            style.count,
                                        )}
                                    >
                                        {alert.count}
                                    </span>
                                    <span className="min-w-0 flex-1">
                                        <span className="block text-sm font-medium text-slate-900">
                                            {alert.title}
                                        </span>
                                        {alert.detail && (
                                            <span className="block text-xs text-slate-500">
                                                {alert.detail}
                                            </span>
                                        )}
                                    </span>
                                    <ChevronRight className="size-4 text-slate-400" />
                                </Link>
                            </li>
                        );
                    })}
                </ul>
            )}
        </Card>
    );
}
