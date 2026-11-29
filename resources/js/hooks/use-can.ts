import { usePage } from '@inertiajs/react';

/**
 * Returns a checker for the signed-in user's permissions (admins receive every permission from the server).
 */
export function useCan(): (permission: string) => boolean {
    const { auth } = usePage().props;

    return (permission: string) => auth.permissions.includes(permission);
}
