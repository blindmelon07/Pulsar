import { Minus, Plus } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { formatQuantity } from '@/lib/format';

export function QuantityStepper({
    label,
    value,
    min = 0,
    max = 9999,
    disabled = false,
    onChange,
}: {
    label: string;
    value: number;
    min?: number;
    max?: number;
    disabled?: boolean;
    onChange: (value: number) => void;
}) {
    return (
        <div className="flex items-center gap-1">
            <Button
                variant="outline"
                size="icon"
                aria-label={`Less ${label}`}
                disabled={disabled || value <= min}
                onClick={() => onChange(Math.max(min, value - 1))}
            >
                <Minus />
            </Button>
            <span className="min-w-9 text-center text-sm font-semibold tabular-nums">
                {formatQuantity(value)}
            </span>
            <Button
                variant="outline"
                size="icon"
                aria-label={`More ${label}`}
                disabled={disabled || value >= max}
                onClick={() => onChange(Math.min(max, value + 1))}
            >
                <Plus />
            </Button>
        </div>
    );
}
