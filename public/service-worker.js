/* Service Worker for WP Web Push */
/* eslint-disable no-restricted-globals */
self.addEventListener('push', function(event) {
  let data = {};
  try { data = event.data ? event.data.json() : {}; } catch (e) { data = {}; }
  const title = data.title || 'Notification';
  const options = {
    body: data.body || '',
    icon: data.icon || '@@WPWP_DEFAULT_ICON@@',
    badge: data.badge || undefined,
    vibrate: Array.isArray(data.vibrate) ? data.vibrate : undefined,
    requireInteraction: !!data.requireInteraction,
    renotify: !!data.renotify,
    data: { url: data.url || '/', tag: data.tag || '' },
    tag: data.tag || undefined,
    actions: Array.isArray(data.actions) ? data.actions : undefined,
  };
  event.waitUntil(self.registration.showNotification(title, options));
});

self.addEventListener('notificationclick', function(event) {
  event.notification.close();
  const targetUrl = (event.notification && event.notification.data && event.notification.data.url) || '/';
  if (event.action === 'view_detail') {
    event.waitUntil(clients.openWindow(targetUrl));
    return;
  }
  event.waitUntil(
    clients.matchAll({ type: 'window', includeUncontrolled: true }).then(function(clientList) {
      for (let i = 0; i < clientList.length; i++) {
        const client = clientList[i];
        if ('focus' in client) return client.focus();
      }
      if (clients.openWindow) return clients.openWindow(targetUrl);
    })
  );
});
