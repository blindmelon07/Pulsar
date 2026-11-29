import { router } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';

type FilterValue = string | number | boolean | null | undefined;

/**
 * Keeps index-page filters in the query string. Text changes are debounced; other changes apply at once.
 */
export function useFilters<T extends Record<string, FilterValue>>(
    url: string,
    initial: T,
) {
    const [filters, setFilters] = useState<T>(initial);
    const timer = useRef<ReturnType<typeof setTimeout> | null>(null);

    useEffect(() => {
        return () => {
            if (timer.current) {
                clearTimeout(timer.current);
            }
        };
    }, []);

    function apply(next: T) {
        const query = Object.fromEntries(
            Object.entries(next).filter(
                ([, value]) =>
                    value !== '' &&
                    value !== null &&
                    value !== undefined &&
                    value !== false,
            ),
        );

        router.get(url, query, {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });
    }

    function update<K extends keyof T>(key: K, value: T[K], debounce = false) {
        const next = { ...filters, [key]: value };
        setFilters(next);

        if (timer.current) {
            clearTimeout(timer.current);
        }

        if (debounce) {
            timer.current = setTimeout(() => apply(next), 350);
        } else {
            apply(next);
        }
    }

    return { filters, update };
}
