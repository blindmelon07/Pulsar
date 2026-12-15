import { Link, router } from '@inertiajs/react';
import { CheckCircle2, Circle } from 'lucide-react';
import { Card, CardHeader } from '@/components/ui/card';
import { cn } from '@/lib/utils';
import { dismiss } from '@/routes/setup-checklist';

export type SetupStep = {
    key: string;
    title: string;
    description: string;
    done: boolean;
    actions: { label: string; href: string }[];
};

/**
 * Dashboard "Get started" list for a new business; each step ticks itself off from real data.
 */
export function SetupChecklist({ steps }: { steps: SetupStep[] }) {
    const doneCount = steps.filter((step) => step.done).length;

    function hide() {
        if (
            window.confirm(
                'Hide this list for everyone? You can still do these steps from the menu.',
            )
        ) {
            router.post(dismiss.url());
        }
    }

    return (
        <Card className="mb-6">
            <CardHeader
                title="Get started"
                description={`${doneCount} of ${steps.length} done. Finish these to get the most out of Pulsar.`}
                actions={
                    <button
                        type="button"
                        onClick={hide}
                        className="text-sm text-slate-500 hover:text-slate-800"
                    >
                        Hide
                    </button>
                }
            />
            <div className="h-1 bg-slate-100">
                <div
                    className="h-1 bg-primary transition-all"
                    style={{ width: `${(doneCount / steps.length) * 100}%` }}
                />
            </div>
            <ul className="divide-y divide-slate-100">
                {steps.map((step) => (
                    <li
                        key={step.key}
                        className="flex flex-col gap-3 px-5 py-3 sm:flex-row sm:items-center"
                    >
                        <div className="flex flex-1 gap-3">
                            {step.done ? (
                                <CheckCircle2 className="mt-0.5 size-5 shrink-0 text-emerald-600" />
                            ) : (
                                <Circle className="mt-0.5 size-5 shrink-0 text-slate-300" />
                            )}
                            <div>
                                <p
                                    className={cn(
                                        'text-sm font-medium',
                                        step.done
                                            ? 'text-slate-400 line-through'
                                            : 'text-slate-900',
                                    )}
                                >
                                    {step.title}
                                </p>
                                {!step.done && (
                                    <p className="text-sm text-slate-500">
                                        {step.description}
                                    </p>
                                )}
                            </div>
                        </div>
                        {!step.done && step.actions.length > 0 && (
                            <div className="flex gap-3 pl-8 sm:pl-0">
                                {step.actions.map((action) => (
                                    <Link
                                        key={action.href}
                                        href={action.href}
                                        className="text-sm font-medium text-primary hover:underline"
                                    >
                                        {action.label}
                                    </Link>
                                ))}
                            </div>
                        )}
                    </li>
                ))}
            </ul>
        </Card>
    );
}
