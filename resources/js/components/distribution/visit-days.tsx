export const WEEKDAYS = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];

/**
 * Toggle buttons for ISO weekdays (1 = Monday … 7 = Sunday).
 */
export function VisitDays({
    value,
    onChange,
}: {
    value: number[];
    onChange: (days: number[]) => void;
}) {
    return (
        <div className="flex flex-wrap gap-1.5">
            {WEEKDAYS.map((label, index) => {
                const day = index + 1;
                const selected = value.includes(day);

                return (
                    <button
                        key={day}
                        type="button"
                        aria-pressed={selected}
                        onClick={() =>
                            onChange(
                                selected
                                    ? value.filter((other) => other !== day)
                                    : [...value, day].sort((a, b) => a - b),
                            )
                        }
                        className={
                            selected
                                ? 'rounded-md bg-primary px-2.5 py-1 text-sm font-medium text-white'
                                : 'rounded-md bg-slate-100 px-2.5 py-1 text-sm text-slate-600 hover:bg-slate-200'
                        }
                    >
                        {label}
                    </button>
                );
            })}
        </div>
    );
}
