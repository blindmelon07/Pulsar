import { Search } from 'lucide-react';
import { useState } from 'react';
import { Input } from '@/components/ui/input';
import { formatMoney } from '@/lib/format';
import { cn } from '@/lib/utils';
import type { MenuItem } from '@/types/dining';

/**
 * The menu as tappable tiles, filtered by category and search.
 */
export function MenuPicker({
    menu,
    onPick,
}: {
    menu: MenuItem[];
    onPick: (item: MenuItem) => void;
}) {
    const [search, setSearch] = useState('');
    const [category, setCategory] = useState<string | null>(null);

    const categories = [
        ...new Set(menu.map((item) => item.category ?? 'Other')),
    ].sort();
    const term = search.trim().toLowerCase();
    const shown = menu.filter(
        (item) =>
            (!category || (item.category ?? 'Other') === category) &&
            item.name.toLowerCase().includes(term),
    );

    return (
        <section className="min-w-0">
            <div className="relative mb-3">
                <Search className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-slate-400" />
                <Input
                    aria-label="Search the menu"
                    placeholder="Search the menu"
                    className="pl-9"
                    value={search}
                    onChange={(e) => setSearch(e.target.value)}
                />
            </div>
            <div className="mb-4 flex gap-2 overflow-x-auto p-px pb-1">
                {[null, ...categories].map((name) => (
                    <button
                        key={name ?? 'all'}
                        type="button"
                        aria-pressed={category === name}
                        onClick={() => setCategory(name)}
                        className={cn(
                            'h-10 rounded-lg px-4 text-sm font-medium whitespace-nowrap',
                            category === name
                                ? 'bg-slate-900 text-white'
                                : 'bg-white text-slate-700 ring-1 ring-slate-200 hover:bg-slate-50',
                        )}
                    >
                        {name ?? 'All'}
                    </button>
                ))}
            </div>
            {shown.length === 0 ? (
                <p className="py-12 text-center text-sm text-slate-500">
                    {menu.length === 0
                        ? 'The menu is empty. Choose what to sell under Menu & recipes.'
                        : 'Nothing on the menu matches.'}
                </p>
            ) : (
                <div className="grid grid-cols-2 gap-3 sm:grid-cols-3 xl:grid-cols-4">
                    {shown.map((item) => (
                        <button
                            key={item.id}
                            type="button"
                            onClick={() => onPick(item)}
                            className="flex min-h-24 flex-col justify-between rounded-xl border border-slate-200 bg-white p-3 text-left transition-colors hover:border-primary focus-visible:ring-2 focus-visible:ring-primary/40 focus-visible:outline-none active:bg-primary-soft"
                        >
                            <span className="text-sm font-medium text-slate-900">
                                {item.name}
                            </span>
                            <span className="text-sm text-slate-600 tabular-nums">
                                {formatMoney(item.price)}
                            </span>
                        </button>
                    ))}
                </div>
            )}
        </section>
    );
}
