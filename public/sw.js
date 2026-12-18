/*
 | PRS service worker. It lets phones install PRS as an app, receive push notifications, and see a
 | friendly page when there's no internet. Real pages are never cached: attendance and payments
 | must always be live, so a page is fetched fresh every time and the offline page only shows when
 | that fails.
 | Note: service workers cannot read GPS — location is only collected by the open punch card page.
 */
const OFFLINE_CACHE = 'prs-offline-v1';
const OFFLINE_FILES = ['/offline.html', '/icons/prs-crest.png', '/fonts/figtree.woff2'];

self.addEventListener('install', (event) => {
    event.waitUntil(caches.open(OFFLINE_CACHE).then((cache) => cache.addAll(OFFLINE_FILES)).then(() => self.skipWaiting()));
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches.keys()
            .then((keys) => Promise.all(keys.filter((k) => k.startsWith('prs-offline-') && k !== OFFLINE_CACHE).map((k) => caches.delete(k))))
            .then(() => self.clients.claim()),
    );
});

self.addEventListener('fetch', (event) => {
    const { request } = event;
    if (request.method !== 'GET') return;

    // Opening a page: always from the network; only when that fails, the offline page.
    if (request.mode === 'navigate') {
        event.respondWith(fetch(request).catch(() => caches.match('/offline.html')));
        return;
    }

    // The offline page's own logo and font.
    const url = new URL(request.url);
    if (url.origin === self.location.origin && OFFLINE_FILES.includes(url.pathname) && url.pathname !== '/offline.html') {
        event.respondWith(fetch(request).catch(() => caches.match(url.pathname)));
    }
});

self.addEventListener('push', (event) => {
    let data = {};
    try {
        data = event.data ? event.data.json() : {};
    } catch {
        data = { title: 'PRS', body: event.data?.text() };
    }

    event.waitUntil(
        self.registration.showNotification(data.title || 'PRS Management System', {
            body: data.body || '',
            icon: '/icons/icon-192.png',
            badge: '/icons/icon-192.png',
            tag: data.tag || 'prs',
            renotify: true,
            data: { url: data.url || '/dashboard' },
        }),
    );
});

self.addEventListener('notificationclick', (event) => {
    event.notification.close();
    const url = new URL(event.notification.data?.url || '/dashboard', self.location.origin);
    if (url.origin !== self.location.origin) return;

    event.waitUntil(
        self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then((clients) => {
            for (const client of clients) {
                if ('focus' in client) {
                    client.navigate(url.href);
                    return client.focus();
                }
            }
            return self.clients.openWindow(url.href);
        }),
    );
});
