import { Link, usePage } from '@inertiajs/react';
import { LogOut, ShieldCheck } from 'lucide-react';
import type { ReactNode } from 'react';
import { Toaster } from '@/components/toaster';
import { logout, security } from '@/routes/admin';
import { index as signUpRequestsIndex } from '@/routes/admin/sign-up-requests';
import { index as tenantsIndex } from '@/routes/admin/tenants';

/**
 * Frame for the platform super-admin panel on the central domain.
 */
export default function AdminLayout({ children }: { children: ReactNode }) {
    const { superAdmin } = usePage().props;

    return (
        <div className="min-h-screen">
            <header className="bg-sidebar text-slate-200">
                <div className="mx-auto flex h-14 max-w-7xl items-center gap-4 px-4 sm:px-6 lg:px-8">
                    <Link
                        href={tenantsIndex.url()}
                        className="flex items-center gap-2 font-semibold text-white"
                    >
                        <span className="flex size-8 items-center justify-center rounded-md bg-white p-1">
                            <img
                                src="/images/pulsar-mark.png"
                                alt=""
                                className="size-full object-contain"
                            />
                        </span>
                        Pulsar admin
                    </Link>
                    <nav className="flex-1 text-sm">
                        <Link
                            href={tenantsIndex.url()}
                            className="rounded-md px-3 py-1.5 hover:bg-sidebar-hover hover:text-white"
                        >
                            Businesses
                        </Link>
                        <Link
                            href={signUpRequestsIndex.url()}
                            className="rounded-md px-3 py-1.5 hover:bg-sidebar-hover hover:text-white"
                        >
                            Sign-up requests
                        </Link>
                    </nav>
                    <span className="hidden text-sm text-slate-400 sm:inline">
                        {superAdmin?.name}
                    </span>
                    <Link
                        href={security.url()}
                        aria-label="Security"
                        title="Security"
                        className="rounded-md p-1.5 text-slate-400 hover:bg-sidebar-hover hover:text-white"
                    >
                        <ShieldCheck className="size-4" />
                    </Link>
                    <Link
                        href={logout.url()}
                        method="post"
                        as="button"
                        aria-label="Sign out"
                        className="rounded-md p-1.5 text-slate-400 hover:bg-sidebar-hover hover:text-white"
                    >
                        <LogOut className="size-4" />
                    </Link>
                </div>
            </header>
            <main className="mx-auto max-w-7xl px-4 py-6 sm:px-6 lg:px-8 lg:py-8">
                {children}
            </main>
            <Toaster />
        </div>
    );
}
