import { useEffect, useState } from 'react';

/**
 * Installing Pulsar as a phone or desktop app (a progressive web app).
 *
 * Android and desktop Chrome/Edge fire `beforeinstallprompt`, which we keep so a button can open the install
 * dialog later. iPhone and iPad have no such event: the app is added from Safari's Share menu, so we show steps.
 */

type InstallPromptEvent = Event & {
    prompt: () => Promise<void>;
    userChoice: Promise<{ outcome: 'accepted' | 'dismissed' }>;
};

let deferredPrompt: InstallPromptEvent | null = null;
const listeners = new Set<() => void>();
const notify = () => listeners.forEach((listener) => listener());

if (typeof window !== 'undefined') {
    window.addEventListener('beforeinstallprompt', (event) => {
        event.preventDefault();
        deferredPrompt = event as InstallPromptEvent;
        notify();
    });
    window.addEventListener('appinstalled', () => {
        deferredPrompt = null;
        notify();
    });
}

/** Register the service worker on every page so the browser treats Pulsar as installable. */
export function registerServiceWorker(): void {
    if (
        typeof navigator === 'undefined' ||
        !('serviceWorker' in navigator) ||
        !window.isSecureContext
    ) {
        return;
    }

    void navigator.serviceWorker.register('/sw.js').catch(() => undefined);
}

/** True when Pulsar is already running as an installed app. */
export function isRunningAsApp(): boolean {
    if (typeof window === 'undefined') {
        return false;
    }

    return (
        window.matchMedia('(display-mode: standalone)').matches ||
        (navigator as Navigator & { standalone?: boolean }).standalone === true
    );
}

/** iPhone or iPad (iPadOS reports itself as a Mac with a touch screen). */
export function isAppleMobile(): boolean {
    if (typeof navigator === 'undefined') {
        return false;
    }

    return (
        /iPhone|iPad|iPod/.test(navigator.userAgent) ||
        (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1)
    );
}

export type InstallState = {
    /** Show an install option at all. */
    available: boolean;
    /** The browser can open its own install dialog (Android, desktop Chrome/Edge). */
    canPrompt: boolean;
    /** iPhone/iPad: show the Add to Home Screen steps instead. */
    needsManualSteps: boolean;
    install: () => Promise<boolean>;
};

export function useInstallApp(): InstallState {
    const [, setVersion] = useState(0);
    const [installed, setInstalled] = useState(false);

    useEffect(() => {
        setInstalled(isRunningAsApp());
        const listener = () => setVersion((version) => version + 1);
        listeners.add(listener);

        return () => {
            listeners.delete(listener);
        };
    }, []);

    const canPrompt = deferredPrompt !== null;
    const needsManualSteps = !canPrompt && isAppleMobile();

    return {
        available: !installed && (canPrompt || needsManualSteps),
        canPrompt,
        needsManualSteps,
        install: async () => {
            if (deferredPrompt === null) {
                return false;
            }

            const event = deferredPrompt;
            await event.prompt();
            const { outcome } = await event.userChoice;
            deferredPrompt = null;
            notify();

            return outcome === 'accepted';
        },
    };
}
