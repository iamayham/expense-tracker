const STATIC_CACHE = 'expense-tracker-static-v6';
const DYNAMIC_CACHE = 'expense-tracker-dynamic-v6';

// Only static files are cached. PHP pages are never cached, so a stale
// login page (old messages, old security token) is never shown again.
const STATIC_ASSETS = [
  './assets/css/style.css',
  './assets/js/app.js',
  './assets/icons/app-icon-192.png?v=2',
  './assets/icons/app-icon-512.png?v=2',
  './offline.html'
];

const isStaticAsset = (url) => {
  return (
    url.pathname.includes('/assets/') ||
    url.pathname.endsWith('/offline.html') ||
    url.pathname.endsWith('/manifest.json')
  );
};

const isDynamicRequest = (url) => {
  return (
    url.pathname.endsWith('.php') ||
    url.pathname.includes('/api/')
  );
};

self.addEventListener('install', (event) => {
  event.waitUntil(
    caches.open(STATIC_CACHE).then((cache) => cache.addAll(STATIC_ASSETS))
  );
  self.skipWaiting();
});

self.addEventListener('activate', (event) => {
  event.waitUntil(
    caches.keys().then((keys) =>
      Promise.all(
        keys
          .filter((key) => key !== STATIC_CACHE && key !== DYNAMIC_CACHE)
          .map((key) => caches.delete(key))
      )
    )
  );
  self.clients.claim();
});

self.addEventListener('fetch', (event) => {
  if (event.request.method !== 'GET') {
    return;
  }

  const requestUrl = new URL(event.request.url);
  const isSameOrigin = requestUrl.origin === self.location.origin;

  if (!isSameOrigin) {
    return;
  }

  // Cache-first for static files.
  if (isStaticAsset(requestUrl)) {
    event.respondWith(
      caches.match(event.request).then((cached) => {
        if (cached) {
          return cached;
        }

        return fetch(event.request).then((response) => {
          if (response.ok) {
            const responseClone = response.clone();
            caches.open(STATIC_CACHE).then((cache) => cache.put(event.request, responseClone));
          }
          return response;
        });
      })
    );
    return;
  }

  // Pages and API calls always come from the network; offline page if that fails.
  if (isDynamicRequest(requestUrl) || event.request.mode === 'navigate') {
    if (event.request.mode !== 'navigate') {
      return;
    }

    event.respondWith(
      fetch(event.request).catch(async () => {
        const offlineFallbackUrl = new URL('./offline.html', self.registration.scope).toString();
        const offlineFallback = await caches.match(offlineFallbackUrl);
        return offlineFallback || new Response('Offline', { status: 503, statusText: 'Offline' });
      })
    );
  }
});

// Web push: show the alert the server sent (budget alerts, monthly summary, tests).
self.addEventListener('push', (event) => {
  let data = {};

  try {
    data = event.data ? event.data.json() : {};
  } catch (error) {
    data = { body: event.data ? event.data.text() : '' };
  }

  const title = data.title || 'Expense Tracker';
  const options = {
    body: data.body || 'You have a new update.',
    icon: new URL('./assets/icons/app-icon-192.png?v=2', self.registration.scope).toString(),
    badge: new URL('./assets/icons/app-icon-192.png?v=2', self.registration.scope).toString(),
    tag: data.tag || 'expense-tracker',
    renotify: true,
    data: { url: data.url || './' }
  };

  event.waitUntil(self.registration.showNotification(title, options));
});

self.addEventListener('notificationclick', (event) => {
  event.notification.close();
  const target = new URL(event.notification.data && event.notification.data.url ? event.notification.data.url : './', self.registration.scope).toString();

  event.waitUntil(
    self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then((clientList) => {
      for (const client of clientList) {
        if (client.url.startsWith(self.registration.scope) && 'focus' in client) {
          client.navigate(target).catch(() => {});
          return client.focus();
        }
      }

      return self.clients.openWindow(target);
    })
  );
});
