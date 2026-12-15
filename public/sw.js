const CACHE_NAME = 'skorpluss-offline-v1';
const OFFLINE_URL = '/offline.html';
const PRECACHE_URLS = [
  OFFLINE_URL,
  '/assets/Maskot_SKORPLUSS.webp',
  '/assets/skorpluss_logo.webp',
];

const CACHE_FIRST_ASSETS = new Set([
  '/assets/Maskot_SKORPLUSS.webp',
  '/assets/skorpluss_logo.webp',
]);

self.addEventListener('install', (event) => {
  event.waitUntil(
    caches
      .open(CACHE_NAME)
      .then((cache) => cache.addAll(PRECACHE_URLS))
      .then(() => self.skipWaiting())
  );
});

self.addEventListener('activate', (event) => {
  event.waitUntil(
    caches
      .keys()
      .then((keys) =>
        Promise.all(
          keys
            .filter((key) => key.startsWith('skorpluss-offline-') && key !== CACHE_NAME)
            .map((key) => caches.delete(key))
        )
      )
      .then(() => self.clients.claim())
  );
});

self.addEventListener('fetch', (event) => {
  const { request } = event;
  if (request.method !== 'GET') return;

  const url = new URL(request.url);
  if (url.origin !== self.location.origin) return;

  // Never intercept API calls so auth and CBT retry/sync logic remain untouched
  if (url.pathname.startsWith('/api/')) return;

  if (CACHE_FIRST_ASSETS.has(url.pathname)) {
    event.respondWith(
      caches.match(request).then((cached) => {
        if (cached) return cached;
        return fetch(request).then((response) => {
          if (response && response.ok) {
            const copy = response.clone();
            caches.open(CACHE_NAME).then((cache) => cache.put(request, copy));
          }
          return response;
        });
      })
    );
    return;
  }

  if (url.pathname === OFFLINE_URL) {
    event.respondWith(
      fetch(request).catch(() => caches.match(OFFLINE_URL))
    );
    return;
  }

  if (request.mode === 'navigate') {
    event.respondWith(
      (async () => {
        try {
          const response = await fetch(request);
          if (response.status === 502 || response.status === 503 || response.status === 504) {
            const cachedOffline = await caches.match(OFFLINE_URL);
            return cachedOffline || response;
          }
          return response;
        } catch (error) {
          const cachedOffline = await caches.match(OFFLINE_URL);
          if (cachedOffline) return cachedOffline;
          throw error;
        }
      })()
    );
  }
});
