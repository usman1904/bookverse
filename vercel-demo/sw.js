const BASE = "/", OFFLINE = "/wp-content/plugins/bookverse-core/assets/offline.html";
/* BookVerse service worker. BASE and OFFLINE are added by inc/pwa.php. */
const CACHE = 'bookverse-demo-1798667534159';
// Order replies are never saved. The cart and checkout pages hold no personal data here.
const PRIVATE = /^\/api\//;

self.addEventListener('install', e => {
  e.waitUntil(caches.open(CACHE).then(c => c.addAll([OFFLINE,'/','/shop/','/cart/','/checkout/','/my-orders/','/demo.js','/demo-data.json'])).then(() => self.skipWaiting()));
});
self.addEventListener('activate', e => {
  e.waitUntil(caches.keys().then(keys => Promise.all(keys.filter(k => k !== CACHE).map(k => caches.delete(k)))).then(() => self.clients.claim()));
});
async function save(req, res) {
  if (res.ok) (await caches.open(CACHE)).put(req, res.clone());
  return res;
}
self.addEventListener('fetch', e => {
  const url = new URL(e.request.url);
  if (e.request.method !== 'GET' || url.origin !== location.origin || !url.pathname.startsWith(BASE)) return;
  const isPrivate = PRIVATE.test(url.pathname + url.search);
  if (e.request.mode === 'navigate') {
    // Pages: try the network first so prices are fresh, then the saved copy, then the offline page.
    e.respondWith(fetch(e.request).then(r => isPrivate ? r : save(e.request, r))
      .catch(async () => (!isPrivate && await caches.match(e.request)) || caches.match(OFFLINE)));
  } else if (!isPrivate && /\.(css|js|json|png|jpe?g|webp|svg|woff2?)$/.test(url.pathname)) {
    // Images, styles and scripts: use the saved copy first because it is faster.
    e.respondWith(caches.match(e.request).then(hit => hit || fetch(e.request).then(r => save(e.request, r))));
  }
});
