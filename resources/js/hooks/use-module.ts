import { usePage } from '@inertiajs/react';

/**
 * Returns a checker for the paid modules in the business's current plan (see App\Enums\Module).
 */
export function useModule(): (module: string) => boolean {
    const { modules } = usePage().props;

    return (module: string) => modules.includes(module);
}
