import { Head, Link } from '@inertiajs/react';
import { Ban } from 'lucide-react';
import { logout } from '@/routes';

export default function Suspended({
    business,
    reason,
}: {
    business: string;
    reason: string | null;
}) {
    return (
        <div className="flex min-h-screen items-center justify-center bg-sidebar px-4">
            <Head title="Account suspended" />
            <div className="flex w-full max-w-md flex-col items-center gap-3 rounded-xl bg-white p-8 text-center shadow-xl">
                <div className="rounded-full bg-red-50 p-3 text-red-600">
                    <Ban className="size-6" />
                </div>
                <h1 className="text-lg font-semibold text-slate-900">
                    {business} is suspended
                </h1>
                <p className="text-sm text-slate-600">
                    {reason ??
                        'This account has been suspended. Your data is safe.'}
                </p>
                <p className="text-sm text-slate-500">
                    Please contact Pulsar support to restore access.
                </p>
                <Link
                    href={logout.url()}
                    method="post"
                    as="button"
                    className="mt-2 text-sm font-medium text-primary hover:underline"
                >
                    Sign out
                </Link>
            </div>
        </div>
    );
}
