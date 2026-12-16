import { Head } from '@inertiajs/react';
import { Printer } from 'lucide-react';
import type { ReactNode } from 'react';
import { useEffect } from 'react';

/**
 * 80mm thermal-printer page. Opens the print dialog automatically.
 */
export function ReceiptPaper({
    title,
    children,
}: {
    title: string;
    children: ReactNode;
}) {
    useEffect(() => {
        const timer = setTimeout(() => window.print(), 400);

        return () => clearTimeout(timer);
    }, []);

    return (
        <div className="min-h-screen bg-slate-100 py-6 print:bg-white print:py-0">
            <Head title={title} />
            <style>
                {'@media print { @page { size: 80mm auto; margin: 4mm; } }'}
            </style>
            {children}
            <div className="mt-4 text-center print:hidden">
                <button
                    type="button"
                    onClick={() => window.print()}
                    className="inline-flex items-center gap-2 rounded-lg bg-primary px-4 py-2 text-sm font-medium text-white"
                >
                    <Printer className="size-4" />
                    Print again
                </button>
            </div>
        </div>
    );
}
