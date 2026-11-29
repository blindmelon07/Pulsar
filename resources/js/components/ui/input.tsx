import type {
    InputHTMLAttributes,
    SelectHTMLAttributes,
    TextareaHTMLAttributes,
} from 'react';
import { cn } from '@/lib/utils';

const control =
    'w-full rounded-lg border border-slate-300 bg-white px-3 text-sm text-slate-900 shadow-sm transition-colors placeholder:text-slate-400 focus:border-primary focus:ring-2 focus:ring-primary/20 focus:outline-none disabled:cursor-not-allowed disabled:bg-slate-100 aria-invalid:border-red-500 aria-invalid:ring-red-500/20';

export function Input({
    className,
    ...props
}: InputHTMLAttributes<HTMLInputElement>) {
    return <input className={cn(control, 'h-10', className)} {...props} />;
}

export function Textarea({
    className,
    rows = 3,
    ...props
}: TextareaHTMLAttributes<HTMLTextAreaElement>) {
    return (
        <textarea
            rows={rows}
            className={cn(control, 'py-2', className)}
            {...props}
        />
    );
}

export function Select({
    className,
    ...props
}: SelectHTMLAttributes<HTMLSelectElement>) {
    return <select className={cn(control, 'h-10 pr-8', className)} {...props} />;
}

type CheckboxProps = Omit<InputHTMLAttributes<HTMLInputElement>, 'type'> & {
    label: string;
    description?: string;
};

export function Checkbox({
    label,
    description,
    className,
    id,
    ...props
}: CheckboxProps) {
    return (
        <label
            htmlFor={id}
            className={cn('flex cursor-pointer items-start gap-3', className)}
        >
            <input
                id={id}
                type="checkbox"
                className="mt-0.5 size-4 rounded border-slate-300 accent-primary"
                {...props}
            />
            <span className="text-sm">
                <span className="font-medium text-slate-800">{label}</span>
                {description && (
                    <span className="block text-slate-500">{description}</span>
                )}
            </span>
        </label>
    );
}
