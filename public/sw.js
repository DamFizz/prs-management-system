/*
 | PRS service worker. It lets phones install PRS as an app and receive push notifications.
 | It deliberately caches nothing: attendance and payments must always be live.
 | Note: service workers cannot read GPS — location is only collected by the open punch card page.
 */
self.addEventListener('install', () => self.skipWaiting());
self.addEventListener('activate', (event) => event.waitUntil(self.clients.claim()));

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
