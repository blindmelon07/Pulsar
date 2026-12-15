import { Head, Link, usePage } from '@inertiajs/react';
import { ChevronLeft, LogOut } from 'lucide-react';
import type { ReactNode } from 'react';
import { InstallAppButton } from '@/components/install-app-button';
import { Toaster } from '@/components/toaster';
import { logout } from '@/routes';
import { home } from '@/routes/field';

/**
 * Phone-first shell for the field app: a slim header with back link, then a single column.
 */
export function FieldLayout({
    title,
    backHref,
    children,
}: {
    title: string;
    backHref?: string;
    children: ReactNode;
}) {
    const { auth } = usePage().props;

    return (
        <div className="min-h-screen bg-slate-100">
            <Head title={title} />
            <header className="sticky top-0 z-20 flex h-14 items-center gap-2 bg-sidebar px-3 text-white">
                {backHref ? (
                    <Link
                        href={backHref}
                        className="rounded-md p-1.5 hover:bg-sidebar-hover"
                        aria-label="Back"
                    >
                        <ChevronLeft className="size-5" />
                    </Link>
                ) : (
                    <Link
                        href={home.url()}
                        className="flex size-8 items-center justify-center rounded-lg bg-primary text-sm font-bold"
                    >
                        P
                    </Link>
                )}
                <h1 className="min-w-0 flex-1 truncate font-semibold">
                    {title}
                </h1>
                <span className="hidden text-xs text-slate-400 sm:inline">
                    {auth.user?.name}
                </span>
                <InstallAppButton variant="icon" />
                <Link
                    href={logout.url()}
                    method="post"
                    as="button"
                    aria-label="Sign out"
                    className="rounded-md p-1.5 text-slate-300 hover:bg-sidebar-hover"
                >
                    <LogOut className="size-4" />
                </Link>
            </header>
            <main className="mx-auto flex max-w-xl flex-col gap-4 p-3 pb-12">
                {children}
            </main>
            <Toaster />
        </div>
    );
}
