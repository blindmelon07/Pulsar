/*
 * Pulsar POS service worker: lets the POS screen open without a connection.
 * - The POS page is network-first: the newest copy when online, the saved copy when offline.
 * - Built assets (hashed file names) and images are cache-first.
 * Nothing else is touched; sales made offline are queued by the page itself, not here.
 */
const CACHE = 'pulsar-pos';
const POS_PATH = '/pos';

self.addEventListener('install', () => self.skipWaiting());
self.addEventListener('activate', (event) =>
    event.waitUntil(self.clients.claim()),
);

self.addEventListener('message', (event) => {
    if (event.data?.type !== 'cache-pos' || !Array.isArray(event.data.urls)) {
        return;
    }

    event.waitUntil(
        caches.open(CACHE).then((cache) =>
            Promise.all(
                event.data.urls
                    .filter(
                        (url) =>
                            new URL(url, self.location.origin).origin ===
                            self.location.origin,
                    )
                    .map((url) =>
                        cache
                            .add(
                                new Request(url, {
                                    credentials: 'same-origin',
                                }),
                            )
                            .catch(() => undefined),
                    ),
            ),
        ),
    );
});

self.addEventListener('fetch', (event) => {
    const request = event.request;

    if (request.method !== 'GET') {
        return;
    }

    const url = new URL(request.url);

    if (url.origin !== self.location.origin) {
        return;
    }

    if (request.mode === 'navigate' && url.pathname === POS_PATH) {
        event.respondWith(
            fetch(request)
                .then((response) => {
                    if (response.ok && !response.redirected) {
                        const copy = response.clone();
                        caches
                            .open(CACHE)
                            .then((cache) => cache.put(POS_PATH, copy));
                    }

                    return response;
                })
                .catch(() =>
                    caches
                        .match(POS_PATH)
                        .then((cached) => cached || Response.error()),
                ),
        );

        return;
    }

    if (
        url.pathname.startsWith('/build/') ||
        url.pathname.startsWith('/images/')
    ) {
        event.respondWith(
            caches.match(request).then(
                (cached) =>
                    cached ||
                    fetch(request).then((response) => {
                        if (response.ok) {
                            const copy = response.clone();
                            caches
                                .open(CACHE)
                                .then((cache) => cache.put(request, copy));
                        }

                        return response;
                    }),
            ),
        );
    }
});
