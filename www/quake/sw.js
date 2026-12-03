/* 地震预警专区 · 离线缓存（作用域 /quake/）
   只缓存页面与图片，安装包（exe/zip）始终走网络。 */
const VERSION = 'eew-quake-v1';
const CORE = [
  '/quake/',
  '/quake/index.html',
  '/quake/manifest.json',
  '/assets/icon.png',
  '/assets/icon-192.png',
  '/assets/icon-512.png',
  '/assets/box.png',
  '/assets/ui-red.png',
  '/assets/ui-yellow.png',
  '/assets/ui-blue.png',
  '/assets/ui-idle.png',
  '/assets/ui-sources.png'
];

self.addEventListener('install', e => {
  e.waitUntil(
    caches.open(VERSION).then(c => c.addAll(CORE)).then(() => self.skipWaiting()).catch(() => self.skipWaiting())
  );
});

self.addEventListener('activate', e => {
  e.waitUntil(
    caches.keys()
      .then(keys => Promise.all(keys.filter(k => k !== VERSION).map(k => caches.delete(k))))
      .then(() => self.clients.claim())
  );
});

self.addEventListener('fetch', e => {
  const req = e.request;
  if (req.method !== 'GET') return;
  const url = new URL(req.url);
  if (url.origin !== self.location.origin) return;
  if (/\.(exe|zip|cer|bat|txt)$/i.test(url.pathname)) return;

  if (req.mode === 'navigate') {
    e.respondWith(
      fetch(req)
        .then(res => {
          const copy = res.clone();
          caches.open(VERSION).then(c => c.put('/quake/index.html', copy)).catch(() => {});
          return res;
        })
        .catch(() => caches.match('/quake/index.html'))
    );
    return;
  }

  e.respondWith(
    caches.match(req).then(cached => {
      const network = fetch(req).then(res => {
        if (res && res.status === 200) {
          const copy = res.clone();
          caches.open(VERSION).then(c => c.put(req, copy)).catch(() => {});
        }
        return res;
      }).catch(() => cached);
      return cached || network;
    })
  );
});
