import { createInertiaApp } from '@inertiajs/react';
import AdminLayout from '@/layouts/admin-layout';
import AppLayout from '@/layouts/app-layout';
import { registerServiceWorker } from '@/lib/install-app';

const appName = import.meta.env.VITE_APP_NAME || 'Pulsar POS';

/** Pages that render full-screen without the sidebar. */
const standalonePages = [
    'auth/',
    'central/',
    'pos/',
    'print/',
    'field/',
    'kitchen/',
];

registerServiceWorker();

void createInertiaApp({
    title: (title) => (title ? `${title} - ${appName}` : appName),
    layout: (name) => {
        if (standalonePages.some((prefix) => name.startsWith(prefix))) {
            return null;
        }

        return name.startsWith('admin/') ? AdminLayout : AppLayout;
    },
    progress: {
        color: '#4f46e5',
    },
});
