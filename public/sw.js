// Shows notifications and opens what they are about. It keeps no copies of
// pages, so nobody ever sees an old one.
self.addEventListener('install', () => self.skipWaiting());
self.addEventListener('activate', (event) => event.waitUntil(self.clients.claim()));

self.addEventListener('push', (event) => {
    const message = event.data?.json() ?? {};

    event.waitUntil(self.registration.showNotification(message.title ?? 'Something new', {
        body: message.body || undefined,
        icon: '/images/brand/app-192.png',
        data: { url: message.url ?? '/' },
    }));
});

self.addEventListener('notificationclick', (event) => {
    event.notification.close();
    const url = new URL(event.notification.data.url, self.location.origin);

    event.waitUntil((async () => {
        const windows = await self.clients.matchAll({ type: 'window', includeUncontrolled: true });
        const open = windows.find((client) => new URL(client.url).pathname === '/');

        // Never over a page somebody may be writing on.
        return open && 'navigate' in open
            ? open.navigate(url.href).then((client) => client?.focus())
            : self.clients.openWindow(url.href);
    })());
});
