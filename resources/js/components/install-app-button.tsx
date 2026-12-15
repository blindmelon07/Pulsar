import { Download, Share, SquarePlus } from 'lucide-react';
import { useState } from 'react';
import { Dialog } from '@/components/ui/dialog';
import { useInstallApp } from '@/lib/install-app';
import { cn } from '@/lib/utils';

type InstallAppButtonProps = {
    /** `sidebar`: full-width row for the dark sidebar; `icon`: small button for a header. */
    variant?: 'sidebar' | 'icon';
};

/**
 * Offers to install Pulsar on the device. Hidden when it is already installed or the browser cannot install it.
 */
export function InstallAppButton({
    variant = 'sidebar',
}: InstallAppButtonProps) {
    const { available, canPrompt, install } = useInstallApp();
    const [showSteps, setShowSteps] = useState(false);

    if (!available) {
        return null;
    }

    const onClick = () => {
        if (canPrompt) {
            void install();
        } else {
            setShowSteps(true);
        }
    };

    return (
        <>
            {variant === 'icon' ? (
                <button
                    type="button"
                    onClick={onClick}
                    aria-label="Install app"
                    title="Install app"
                    className="rounded-md p-1.5 text-slate-300 hover:bg-sidebar-hover"
                >
                    <Download className="size-4" />
                </button>
            ) : (
                <button
                    type="button"
                    onClick={onClick}
                    className={cn(
                        'flex w-full items-center gap-3 rounded-lg px-3 py-2 text-sm text-slate-300',
                        'hover:bg-sidebar-hover hover:text-white',
                    )}
                >
                    <Download className="size-4" />
                    Install app
                </button>
            )}
            <Dialog
                open={showSteps}
                onClose={() => setShowSteps(false)}
                title="Add Pulsar to your Home Screen"
                description="Open it from its own icon, full screen, like any other app."
            >
                <ol className="flex flex-col gap-3 text-sm text-slate-700">
                    <li className="flex items-start gap-3">
                        <span className="flex size-6 shrink-0 items-center justify-center rounded-full bg-primary-soft text-xs font-semibold text-primary">
                            1
                        </span>
                        <span>
                            In Safari, tap the <b>Share</b> button{' '}
                            <Share className="inline size-4 align-text-bottom" />{' '}
                            at the bottom of the screen (top right on iPad).
                        </span>
                    </li>
                    <li className="flex items-start gap-3">
                        <span className="flex size-6 shrink-0 items-center justify-center rounded-full bg-primary-soft text-xs font-semibold text-primary">
                            2
                        </span>
                        <span>
                            Scroll down and tap <b>Add to Home Screen</b>{' '}
                            <SquarePlus className="inline size-4 align-text-bottom" />
                            .
                        </span>
                    </li>
                    <li className="flex items-start gap-3">
                        <span className="flex size-6 shrink-0 items-center justify-center rounded-full bg-primary-soft text-xs font-semibold text-primary">
                            3
                        </span>
                        <span>
                            Tap <b>Add</b>. Pulsar POS appears on your Home
                            Screen.
                        </span>
                    </li>
                </ol>
                <p className="mt-4 text-xs text-slate-500">
                    On iOS 16.3 or older, this only works in Safari.
                </p>
            </Dialog>
        </>
    );
}
