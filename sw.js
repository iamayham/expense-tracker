const STATIC_CACHE = 'expense-tracker-static-v15';
const DYNAMIC_CACHE = 'expense-tracker-dynamic-v7';

// Only static files are cached. PHP pages are never cached, so a stale
// login page (old messages, old security token) is never shown again.
const STATIC_ASSETS = [
  './assets/css/style.css',
  './assets/js/app.js',
  './assets/js/offline-expenses.js?v=5',
  './assets/icons/app-icon-192.png?v=2',
  './assets/icons/app-icon-512.png?v=2',
  './offline.html',
  './waking.html'
];

// On the free plan the server sleeps when nobody uses it and takes up to a
// minute to start. If a page has not answered after this long, the app shows
// its own waking-up screen at once instead of a blank one.
const WAKING_AFTER_MS = 3500;

const isStaticAsset = (url) => {
  return (
    url.pathname.includes('/assets/') ||
    url.pathname.endsWith('/offline.html') ||
    url.pathname.endsWith('/waking.html') ||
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
    caches.open(STATIC_CACHE).then((cache) =>
      cache.addAll(STATIC_ASSETS.map((path) => new Request(new URL(path, self.registration.scope), { cache: 'reload' })))
    )
  );
});

// Activate updates only on request (or normally once the older tabs close).
self.addEventListener('message', (event) => {
  if (event.data && event.data.type === 'ACTIVATE_EXPENSE_TRACKER_UPDATE') {
    event.waitUntil(self.skipWaiting());
  }
});

self.addEventListener('activate', (event) => {
  event.waitUntil(
    caches.keys().then((keys) =>
      Promise.all(
        keys
          .filter((key) => /^expense-tracker-(static|dynamic)-/.test(key) && key !== STATIC_CACHE && key !== DYNAMIC_CACHE)
          .map((key) => caches.delete(key))
      )
    ).then(() => self.clients.claim())
  );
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

    const page = fetch(event.request);
    const offline = async () => {
      const offlineFallbackUrl = new URL('./offline.html', self.registration.scope).toString();
      const offlineFallback = await caches.match(offlineFallbackUrl);
      return offlineFallback ? Response.redirect(offlineFallbackUrl, 302)
        : new Response('Offline', { status: 503, statusText: 'Offline' });
    };

    // The waking screen waits for the server itself, then opens this same page.
    // It is used only for plain page opens, never after a form was sent.
    const waking = new Promise((resolve) => {
      // Downloads and API addresses keep waiting as before.
      if (requestUrl.pathname.includes('/api/') || requestUrl.pathname.includes('export')) {
        return;
      }
      setTimeout(async () => {
        const wakingUrl = new URL('./waking.html', self.registration.scope);
        const cached = await caches.match(wakingUrl.toString());
        if (!cached) {
          return;
        }
        const body = await cached.text();
        const target = JSON.stringify(event.request.url).replace(/</g, '\\u003c');
        const base = JSON.stringify(self.registration.scope).replace(/</g, '\\u003c');
        resolve(new Response(
          body.replace('<head>', '<head><base href=' + base + '><script>window.WAKING_TARGET = ' + target + ';</script>'),
          { headers: { 'Content-Type': 'text/html; charset=utf-8', 'Cache-Control': 'no-store' } }
        ));
      }, WAKING_AFTER_MS);
    });

    event.respondWith(
      Promise.race([page, waking]).catch(() => page.catch(offline)).then((response) => response, offline)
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
