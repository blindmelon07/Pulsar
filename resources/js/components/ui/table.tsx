import type {
    HTMLAttributes,
    TdHTMLAttributes,
    ThHTMLAttributes,
} from 'react';
import { cn } from '@/lib/utils';

export function Table({
    className,
    ...props
}: HTMLAttributes<HTMLTableElement>) {
    return (
        <div className="overflow-x-auto">
            <table
                className={cn('w-full text-left text-sm', className)}
                {...props}
            />
        </div>
    );
}

export function THead(props: HTMLAttributes<HTMLTableSectionElement>) {
    return (
        <thead
            className="border-b border-slate-200 bg-slate-50/80 text-xs font-medium tracking-wide text-slate-500 uppercase"
            {...props}
        />
    );
}

export function TBody(props: HTMLAttributes<HTMLTableSectionElement>) {
    return <tbody className="divide-y divide-slate-100" {...props} />;
}

export function TR({
    className,
    ...props
}: HTMLAttributes<HTMLTableRowElement>) {
    return (
        <tr
            className={cn('transition-colors hover:bg-slate-50/70', className)}
            {...props}
        />
    );
}

export function TH({
    className,
    ...props
}: ThHTMLAttributes<HTMLTableCellElement>) {
    return (
        <th
            className={cn('px-4 py-3 font-medium whitespace-nowrap', className)}
            {...props}
        />
    );
}

export function TD({
    className,
    ...props
}: TdHTMLAttributes<HTMLTableCellElement>) {
    return (
        <td
            className={cn('px-4 py-3 align-middle text-slate-700', className)}
            {...props}
        />
    );
}
