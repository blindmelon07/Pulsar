import { Head, Link, router, usePoll } from '@inertiajs/react';
import { ArrowLeft, ChefHat } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { Toaster } from '@/components/toaster';
import { elapsed, formatQuantity } from '@/lib/format';
import { cn } from '@/lib/utils';
import { dashboard } from '@/routes';
import { index } from '@/routes/kitchen';
import { advance } from '@/routes/kitchen/items';
import type { Option } from '@/types';

type TicketItem = {
    id: number;
    name: string;
    quantity: number;
    unit_name: string | null;
    modifiers: string[];
    notes: string | null;
    station: string | null;
    status: string;
    status_label: string;
    next: string | null;
};

type Ticket = {
    key: string;
    number: string;
    title: string;
    type: string;
    round: number;
    server: string;
    sent_at: string;
    items: TicketItem[];
};

const actions: Record<string, string> = {
    preparing: 'Start',
    ready: 'Ready',
    served: 'Served',
};

const actionColors: Record<string, string> = {
    preparing: 'bg-slate-800 hover:bg-slate-700',
    ready: 'bg-emerald-600 hover:bg-emerald-700',
    served: 'bg-sky-700 hover:bg-sky-800',
};

/** A short beep. Browsers stay silent until someone has tapped the page once. */
function beep() {
    try {
        const audio = new AudioContext();
        const tone = audio.createOscillator();
        const volume = audio.createGain();
        tone.frequency.value = 880;
        volume.gain.value = 0.2;
        tone.connect(volume).connect(audio.destination);
        tone.start();
        tone.stop(audio.currentTime + 0.25);
        tone.onended = () => void audio.close();
    } catch {
        // No sound on this device; the ticket is still on the screen.
    }
}

function waitColor(sentAt: string): string {
    const minutes = (Date.now() - new Date(sentAt).getTime()) / 60_000;

    if (minutes >= 20) {
        return 'bg-red-600 text-white';
    }

    return minutes >= 10
        ? 'bg-amber-400 text-slate-900'
        : 'bg-slate-200 text-slate-900';
}

export default function Kitchen({
    tickets,
    station,
    stations,
}: {
    tickets: Ticket[];
    station: string | null;
    stations: Option[];
}) {
    const [busy, setBusy] = useState<number | null>(null);
    const seen = useRef(new Set(tickets.map((ticket) => ticket.key)));
    usePoll(5_000, { only: ['tickets'] }, { keepAlive: true });

    useEffect(() => {
        if (tickets.some((ticket) => !seen.current.has(ticket.key))) {
            beep();
        }

        seen.current = new Set(tickets.map((ticket) => ticket.key));
    }, [tickets]);

    function move(item: TicketItem) {
        router.post(
            advance.url(item.id),
            { status: item.next },
            {
                preserveScroll: true,
                preserveState: true,
                onStart: () => setBusy(item.id),
                onFinish: () => setBusy(null),
            },
        );
    }

    const tabs = [{ value: '', label: 'All' }, ...stations];

    return (
        <div className="min-h-screen bg-slate-100">
            <Head title="Kitchen & bar" />
            <header className="sticky top-0 z-20 flex h-14 items-center gap-3 bg-sidebar px-4 text-white">
                <Link
                    href={dashboard.url()}
                    className="flex items-center gap-2 rounded-md px-2 py-1 text-sm text-slate-300 hover:bg-sidebar-hover hover:text-white"
                >
                    <ArrowLeft className="size-4" />
                    Back
                </Link>
                <nav className="flex gap-1">
                    {tabs.map((tab) => (
                        <Link
                            key={tab.value}
                            href={index.url(
                                tab.value
                                    ? { query: { station: tab.value } }
                                    : undefined,
                            )}
                            className={cn(
                                'rounded-md px-4 py-2 text-sm font-medium',
                                (station ?? '') === tab.value
                                    ? 'bg-white text-slate-900'
                                    : 'text-slate-300 hover:bg-sidebar-hover',
                            )}
                        >
                            {tab.label}
                        </Link>
                    ))}
                </nav>
                <span className="ml-auto text-sm text-slate-300">
                    {tickets.length} ticket{tickets.length === 1 ? '' : 's'}
                </span>
            </header>
            {tickets.length === 0 ? (
                <div className="flex flex-col items-center py-32 text-center text-slate-500">
                    <ChefHat className="mb-3 size-12 text-slate-300" />
                    <p className="text-lg font-medium text-slate-700">
                        No orders waiting
                    </p>
                    <p className="text-sm">
                        New orders appear here by themselves.
                    </p>
                </div>
            ) : (
                <div className="grid items-start gap-4 p-4 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
                    {tickets.map((ticket) => (
                        <article
                            key={ticket.key}
                            className="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm"
                        >
                            <div
                                className={cn(
                                    'flex items-start justify-between gap-2 px-4 py-3',
                                    waitColor(ticket.sent_at),
                                )}
                            >
                                <div className="min-w-0">
                                    <p className="truncate text-lg font-bold">
                                        {ticket.title}
                                    </p>
                                    <p className="text-xs">
                                        {ticket.type} · round {ticket.round} ·{' '}
                                        {ticket.server}
                                    </p>
                                </div>
                                <p className="text-lg font-bold whitespace-nowrap tabular-nums">
                                    {elapsed(ticket.sent_at)}
                                </p>
                            </div>
                            <ul className="divide-y divide-slate-100">
                                {ticket.items.map((item) => (
                                    <li
                                        key={item.id}
                                        className="flex items-start gap-3 px-4 py-3"
                                    >
                                        <span className="text-xl font-bold text-slate-900 tabular-nums">
                                            {formatQuantity(item.quantity)}
                                        </span>
                                        <div className="min-w-0 flex-1">
                                            <p className="font-semibold text-slate-900">
                                                {item.name}
                                                {item.unit_name &&
                                                    ` (${item.unit_name})`}
                                            </p>
                                            {item.modifiers.map((modifier) => (
                                                <p
                                                    key={modifier}
                                                    className="text-sm text-slate-700"
                                                >
                                                    {modifier}
                                                </p>
                                            ))}
                                            {item.notes && (
                                                <p className="mt-1 rounded bg-amber-100 px-2 py-1 text-sm font-medium text-amber-900">
                                                    {item.notes}
                                                </p>
                                            )}
                                            <p className="mt-1 text-xs text-slate-500">
                                                {item.status_label}
                                                {!station &&
                                                    item.station &&
                                                    ` · ${item.station}`}
                                            </p>
                                        </div>
                                        {item.next && (
                                            <button
                                                type="button"
                                                disabled={busy === item.id}
                                                onClick={() => move(item)}
                                                className={cn(
                                                    'h-12 min-w-20 rounded-lg px-3 text-sm font-semibold text-white disabled:opacity-50',
                                                    actionColors[item.next],
                                                )}
                                            >
                                                {actions[item.next]}
                                            </button>
                                        )}
                                    </li>
                                ))}
                            </ul>
                        </article>
                    ))}
                </div>
            )}
            <Toaster />
        </div>
    );
}
