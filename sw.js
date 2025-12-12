/* CitraDesa SW – basic app shell + runtime caches */
const STATIC_CACHE  = 'cd-static-v1';
const RUNTIME_CACHE = 'cd-runtime-v1';
const TILE_CACHE    = 'cd-tiles-v1';

const STATIC_ASSETS = [
  '/public/offline.html',
  '/public/icons/icon-192.png',
  '/public/icons/icon-512.png',
];

self.addEventListener('install', (e) => {
  self.skipWaiting();
  e.waitUntil(caches.open(STATIC_CACHE).then(c => c.addAll(STATIC_ASSETS)));
});

self.addEventListener('activate', (e) => {
  e.waitUntil((async () => {
    const keys = await caches.keys();
    await Promise.all(keys.map(k => {
      if (![STATIC_CACHE, RUNTIME_CACHE, TILE_CACHE].includes(k)) return caches.delete(k);
    }));
    await self.clients.claim();
  })());
});

// helper trim cache size
async function trimCache(cacheName, maxEntries = 120) {
  const cache = await caches.open(cacheName);
  const keys = await cache.keys();
  if (keys.length > maxEntries) {
    await cache.delete(keys[0]);
    await trimCache(cacheName, maxEntries);
  }
}

self.addEventListener('fetch', (e) => {
  const req = e.request;

  // Bypass non-GET
  if (req.method !== 'GET') return;

  const url = new URL(req.url);

  // 1) HTML navigations: network-first, fallback offline
  if (req.mode === 'navigate' || (req.headers.get('accept')||'').includes('text/html')) {
    e.respondWith((async () => {
      try {
        const net = await fetch(req);
        const cache = await caches.open(RUNTIME_CACHE);
        cache.put(req, net.clone());
        return net;
      } catch (err) {
        const cache = await caches.open(RUNTIME_CACHE);
        const cached = await cache.match(req);
        return cached || caches.match('/public/offline.html');
      }
    })());
    return;
  }

  // 2) Skip caching API dinamis & GeoJSON publik biar data selalu segar
  if (url.pathname.startsWith('/public/api/')) {
    e.respondWith(fetch(req).catch(() => caches.match('/public/offline.html')));
    return;
  }

  // 3) Map tiles (OSM / Esri / CARTO): SWR + batasi ukuran cache
  const isTile = (
    url.hostname.endsWith('tile.openstreetmap.org') ||
    url.hostname.includes('arcgisonline.com') ||
    url.hostname.includes('cartocdn.com')
  );
  if (isTile) {
    e.respondWith((async () => {
      const cache = await caches.open(TILE_CACHE);
      const hit = await cache.match(req);
      const fetchAndUpdate = fetch(req).then(res => {
        cache.put(req, res.clone());
        trimCache(TILE_CACHE, 150);
        return res;
      }).catch(() => hit);
      return hit || fetchAndUpdate;
    })());
    return;
  }

  // 4) Assets (css/js/fonts/img) – stale-while-revalidate
  if (/\.(?:css|js|woff2?|ttf|eot|png|jpe?g|gif|svg)$/i.test(url.pathname)) {
    e.respondWith((async () => {
      const cache = await caches.open(RUNTIME_CACHE);
      const hit = await cache.match(req);
      const fetchAndUpdate = fetch(req).then(res => {
        cache.put(req, res.clone());
        trimCache(RUNTIME_CACHE, 200);
        return res;
      }).catch(() => hit);
      return hit || fetchAndUpdate;
    })());
    return;
  }

  // default pass-through
  e.respondWith(fetch(req).catch(() => caches.match('/public/offline.html')));
});
