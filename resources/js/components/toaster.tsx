import { router } from '@inertiajs/react';
import { CircleAlert, CircleCheck, X } from 'lucide-react';
import { useEffect, useState } from 'react';
import type { Toast } from '@/types';
import { cn } from '@/lib/utils';

type QueuedToast = Toast & { id: number };

/**
 * Shows the `toast` flash value sent by controllers via Inertia::flash().
 */
export function Toaster() {
    const [toasts, setToasts] = useState<QueuedToast[]>([]);

    useEffect(() => {
        return router.on('flash', (event) => {
            const toast = event.detail.flash.toast;

            if (!toast) {
                return;
            }

            const id = Date.now() + Math.random();
            setToasts((current) => [...current, { ...toast, id }]);
            setTimeout(
                () =>
                    setToasts((current) =>
                        current.filter((item) => item.id !== id),
                    ),
                toast.type === 'error' ? 7000 : 4000,
            );
        });
    }, []);

    return (
        <div className="pointer-events-none fixed right-4 bottom-4 z-[60] flex w-full max-w-sm flex-col gap-2">
            {toasts.map((toast) => (
                <div
                    key={toast.id}
                    role="status"
                    className={cn(
                        'pointer-events-auto flex items-start gap-3 rounded-lg border bg-white p-3 pr-2 text-sm shadow-lg',
                        toast.type === 'error'
                            ? 'border-red-200'
                            : 'border-emerald-200',
                    )}
                >
                    {toast.type === 'error' ? (
                        <CircleAlert className="mt-0.5 size-4 shrink-0 text-red-600" />
                    ) : (
                        <CircleCheck className="mt-0.5 size-4 shrink-0 text-emerald-600" />
                    )}
                    <p className="flex-1 text-slate-700">{toast.message}</p>
                    <button
                        type="button"
                        aria-label="Dismiss"
                        onClick={() =>
                            setToasts((current) =>
                                current.filter((item) => item.id !== toast.id),
                            )
                        }
                        className="rounded p-0.5 text-slate-400 hover:text-slate-600"
                    >
                        <X className="size-4" />
                    </button>
                </div>
            ))}
        </div>
    );
}
