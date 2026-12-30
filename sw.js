const CACHE_PREFIX = 'buttercrunch-' + self.registration.scope;
const CACHE_NAME = CACHE_PREFIX + 'v4.3';
const PRECACHE = [
  './offline.html',
  './assets/placeholder.svg',
  './assets/css/buttercrunch.css',
  './assets/js/buttercrunch.js'
];

self.addEventListener('install', (event) => {
  event.waitUntil(
    caches.open(CACHE_NAME).then((cache) => cache.addAll(PRECACHE)).catch(() => {})
  );
  self.skipWaiting();
});

self.addEventListener('activate', (event) => {
  event.waitUntil(
    caches.keys().then((keys) =>
      Promise.all(keys.filter((k) => (k.startsWith(CACHE_PREFIX) && k !== CACHE_NAME) || (k === 'buttercrunch-v3' && self.location.pathname === '/buttercrunch/sw.js')).map((k) => caches.delete(k)))
    )
  );
  event.waitUntil(self.clients.claim());
});

self.addEventListener('fetch', (event) => {
  if (event.request.method !== 'GET') return;
  const url = new URL(event.request.url);
  if (!url.href.startsWith(self.registration.scope)) return;

  if (event.request.mode === 'navigate') {
    event.respondWith(
      fetch(event.request).catch(() => caches.match('./offline.html'))
    );
    return;
  }

  if (url.href.startsWith(self.registration.scope + 'assets/') && /\.(css|js|svg|webp|png|jpg|jpeg|woff2?)$/i.test(url.pathname)) {
    event.respondWith(
      caches.match(event.request).then((cached) =>
        cached || fetch(event.request).then((res) => {
          if (res && res.status === 200) {
            const copy = res.clone();
            caches.open(CACHE_NAME).then((c) => c.put(event.request, copy));
          }
          return res;
        }).catch(() => cached)
      )
    );
  }
});
