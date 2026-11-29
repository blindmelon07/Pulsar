import { router } from '@inertiajs/react';
import { Trash2 } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { Dialog } from '@/components/ui/dialog';

type ConfirmDeleteProps = {
    url: string;
    title: string;
    message: string;
    label?: string;
    iconOnly?: boolean;
};

/**
 * A delete button that asks for confirmation before sending the DELETE request.
 */
export function ConfirmDelete({
    url,
    title,
    message,
    label = 'Delete',
    iconOnly = false,
}: ConfirmDeleteProps) {
    const [open, setOpen] = useState(false);
    const [processing, setProcessing] = useState(false);

    function confirm() {
        router.delete(url, {
            preserveScroll: true,
            onStart: () => setProcessing(true),
            onFinish: () => {
                setProcessing(false);
                setOpen(false);
            },
        });
    }

    return (
        <>
            {iconOnly ? (
                <Button
                    variant="ghost"
                    size="icon"
                    aria-label={label}
                    onClick={() => setOpen(true)}
                    className="text-slate-400 hover:text-red-600"
                >
                    <Trash2 />
                </Button>
            ) : (
                <Button variant="outline" onClick={() => setOpen(true)}>
                    <Trash2 />
                    {label}
                </Button>
            )}
            <Dialog open={open} onClose={() => setOpen(false)} title={title}>
                <p className="text-sm text-slate-600">{message}</p>
                <div className="mt-6 flex justify-end gap-2">
                    <Button variant="outline" onClick={() => setOpen(false)}>
                        Cancel
                    </Button>
                    <Button
                        variant="danger"
                        onClick={confirm}
                        disabled={processing}
                    >
                        {label}
                    </Button>
                </div>
            </Dialog>
        </>
    );
}
