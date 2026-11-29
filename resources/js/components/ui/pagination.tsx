import { Link } from '@inertiajs/react';
import type { Paginated } from '@/types';
import { cn } from '@/lib/utils';

/**
 * Footer for a Laravel paginator: "Showing x to y of z" and page links.
 */
export function Pagination<T>({ paginator }: { paginator: Paginated<T> }) {
    if (paginator.total === 0) {
        return null;
    }

    return (
        <div className="flex flex-col items-center justify-between gap-3 border-t border-slate-100 px-4 py-3 text-sm text-slate-500 sm:flex-row">
            <p>
                Showing{' '}
                <span className="font-medium text-slate-700">
                    {paginator.from}
                </span>{' '}
                to{' '}
                <span className="font-medium text-slate-700">
                    {paginator.to}
                </span>{' '}
                of{' '}
                <span className="font-medium text-slate-700">
                    {paginator.total}
                </span>
            </p>
            {paginator.last_page > 1 && (
                <nav className="flex flex-wrap gap-1">
                    {paginator.links.map((link, index) => {
                        const label = link.label
                            .replace('&laquo;', '‹')
                            .replace('&raquo;', '›')
                            .replace(/pagination\.(previous|next)/, (_, dir) =>
                                dir === 'previous' ? '‹ Prev' : 'Next ›',
                            );

                        return link.url ? (
                            <Link
                                key={index}
                                href={link.url}
                                preserveScroll
                                preserveState
                                className={cn(
                                    'min-w-8 rounded-md px-2.5 py-1 text-center',
                                    link.active
                                        ? 'bg-primary text-white'
                                        : 'text-slate-600 hover:bg-slate-100',
                                )}
                            >
                                {label}
                            </Link>
                        ) : (
                            <span
                                key={index}
                                className="min-w-8 px-2.5 py-1 text-center text-slate-300"
                            >
                                {label}
                            </span>
                        );
                    })}
                </nav>
            )}
        </div>
    );
}
