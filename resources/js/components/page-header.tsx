import { Head, Link } from '@inertiajs/react';
import { ChevronLeft } from 'lucide-react';
import type { ReactNode } from 'react';

type PageHeaderProps = {
    title: string;
    description?: string;
    backHref?: string;
    actions?: ReactNode;
};

/**
 * Page title (also sets the document title), optional back link and action buttons.
 */
export function PageHeader({
    title,
    description,
    backHref,
    actions,
}: PageHeaderProps) {
    return (
        <>
            <Head title={title} />
            <div className="mb-6 flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
                <div>
                    {backHref && (
                        <Link
                            href={backHref}
                            className="mb-2 inline-flex items-center gap-1 text-sm text-slate-500 hover:text-slate-800"
                        >
                            <ChevronLeft className="size-4" />
                            Back
                        </Link>
                    )}
                    <h1 className="text-2xl font-semibold tracking-tight text-slate-900">
                        {title}
                    </h1>
                    {description && (
                        <p className="mt-1 text-sm text-slate-500">
                            {description}
                        </p>
                    )}
                </div>
                {actions && (
                    <div className="flex flex-wrap items-center gap-2">
                        {actions}
                    </div>
                )}
            </div>
        </>
    );
}
