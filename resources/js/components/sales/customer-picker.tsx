import { useHttp } from '@inertiajs/react';
import { Search, UserRound, X } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { Input } from '@/components/ui/input';
import { formatMoney } from '@/lib/format';
import { customers as lookupCustomers } from '@/routes/lookup';
import type { LookupCustomer } from '@/types/sales';

type CustomerPickerProps = {
    value: LookupCustomer | null;
    onChange: (customer: LookupCustomer | null) => void;
    placeholder?: string;
    allowClear?: boolean;
};

export function CustomerPicker({
    value,
    onChange,
    placeholder = 'Search customer by name, code or phone',
    allowClear = true,
}: CustomerPickerProps) {
    const http = useHttp<Record<string, never>, LookupCustomer[]>({});
    const [search, setSearch] = useState('');
    const [results, setResults] = useState<LookupCustomer[]>([]);
    const [open, setOpen] = useState(false);
    const timer = useRef<ReturnType<typeof setTimeout> | null>(null);

    useEffect(() => {
        return () => {
            if (timer.current) {
                clearTimeout(timer.current);
            }
        };
    }, []);

    function onSearch(term: string) {
        setSearch(term);

        if (timer.current) {
            clearTimeout(timer.current);
        }

        if (term.trim().length < 2) {
            setResults([]);
            setOpen(false);

            return;
        }

        timer.current = setTimeout(() => {
            void http
                .get(lookupCustomers.url({ query: { search: term.trim() } }))
                .then((found) => {
                    setResults(found);
                    setOpen(true);
                });
        }, 250);
    }

    if (value) {
        return (
            <div className="flex items-center gap-3 rounded-lg border border-slate-200 bg-slate-50 px-3 py-2">
                <UserRound className="size-5 shrink-0 text-slate-400" />
                <div className="min-w-0 flex-1">
                    <p className="truncate text-sm font-medium text-slate-900">
                        {value.name}
                    </p>
                    <p className="text-xs text-slate-500">
                        {value.code} ·{' '}
                        {value.payment_terms_days > 0
                            ? `${value.payment_terms_days}-day terms`
                            : 'Cash terms'}
                        {value.balance && Number(value.balance) > 0 && (
                            <span className="ml-1 text-amber-700">
                                · owes {formatMoney(value.balance)}
                            </span>
                        )}
                    </p>
                </div>
                {allowClear && (
                    <button
                        type="button"
                        onClick={() => onChange(null)}
                        className="rounded p-1 text-slate-400 hover:bg-white hover:text-slate-700"
                        aria-label="Remove customer"
                    >
                        <X className="size-4" />
                    </button>
                )}
            </div>
        );
    }

    return (
        <div className="relative">
            <Search className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-slate-400" />
            <Input
                value={search}
                onChange={(e) => onSearch(e.target.value)}
                onBlur={() => setTimeout(() => setOpen(false), 150)}
                placeholder={placeholder}
                className="pl-9"
                aria-label="Search customers"
                autoComplete="off"
            />
            {open && (
                <ul className="absolute z-30 mt-1 max-h-72 w-full overflow-y-auto rounded-lg border border-slate-200 bg-white shadow-lg">
                    {results.length === 0 && (
                        <li className="px-3 py-2 text-sm text-slate-500">
                            No customers found.
                        </li>
                    )}
                    {results.map((customer) => (
                        <li key={customer.id}>
                            <button
                                type="button"
                                onMouseDown={(e) => {
                                    e.preventDefault();
                                    onChange(customer);
                                    setSearch('');
                                    setOpen(false);
                                }}
                                className="w-full px-3 py-2 text-left hover:bg-slate-50"
                            >
                                <p className="text-sm font-medium text-slate-900">
                                    {customer.name}
                                </p>
                                <p className="text-xs text-slate-500">
                                    {customer.code}
                                    {customer.phone && ` · ${customer.phone}`}
                                </p>
                            </button>
                        </li>
                    ))}
                </ul>
            )}
        </div>
    );
}
