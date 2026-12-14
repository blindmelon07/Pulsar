import type { Company } from '@/components/company';
import { CompanyLogo } from '@/components/company';
import { Head } from '@inertiajs/react';
import { Printer } from 'lucide-react';
import type { ReactNode } from 'react';

export type PrintTrip = {
    number: string;
    trip_date: string;
    warehouse: string;
    vehicle: string | null;
    driver: string | null;
    company: Company;
};

/**
 * A4 printable page for trip documents (pick list, loading sheet, collection list).
 */
export function PrintSheet({
    title,
    trip,
    children,
}: {
    title: string;
    trip: PrintTrip;
    children: ReactNode;
}) {
    return (
        <div className="min-h-screen bg-slate-100 py-6 print:bg-white print:py-0">
            <Head title={`${title} ${trip.number}`} />
            <style>
                {'@media print { @page { size: A4; margin: 12mm; } }'}
            </style>
            <div className="mx-auto max-w-3xl bg-white p-8 text-sm text-black shadow print:max-w-none print:p-0 print:shadow-none">
                <div className="mb-6 flex items-start justify-between border-b border-black pb-3">
                    <div className="flex items-start gap-3">
                        <CompanyLogo company={trip.company} />
                        <div>
                            <p className="text-lg font-bold">
                                {trip.company.name}
                            </p>
                            <p className="text-base font-semibold uppercase">
                                {title}
                            </p>
                        </div>
                    </div>
                    <div className="text-right">
                        <p className="font-semibold">Trip {trip.number}</p>
                        <p>{trip.trip_date}</p>
                        <p>From: {trip.warehouse}</p>
                        <p>
                            {trip.vehicle ?? 'No vehicle'} ·{' '}
                            {trip.driver ?? 'No driver'}
                        </p>
                    </div>
                </div>
                {children}
                <div className="mt-10 grid grid-cols-2 gap-10 text-xs">
                    <div className="border-t border-black pt-1">
                        Prepared by
                    </div>
                    <div className="border-t border-black pt-1">
                        Checked / received by
                    </div>
                </div>
            </div>
            <div className="mt-4 text-center print:hidden">
                <button
                    type="button"
                    onClick={() => window.print()}
                    className="inline-flex items-center gap-2 rounded-lg bg-primary px-4 py-2 text-sm font-medium text-white"
                >
                    <Printer className="size-4" />
                    Print
                </button>
            </div>
        </div>
    );
}
