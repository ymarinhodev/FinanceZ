'use strict';
/* Cache apenas de arquivos estáticos. Páginas e /api nunca são armazenadas. */
const CACHE = 'financez-static-v2';
const FILES = ['/offline.html', '/manifest.json', '/assets/icons/icon-192.png', '/src/css/app.css', '/src/css/login.css', '/src/css/responsive.css',
  ...['login', 'api', 'app', 'dashboard', 'transactions', 'charts', 'budgets', 'cards', 'goals', 'manage'].map((n) => `/src/js/${n}.js`)];
self.addEventListener('install', (e) => { e.waitUntil(caches.open(CACHE).then((c) => c.addAll(FILES)).then(() => self.skipWaiting())); });
self.addEventListener('activate', (e) => {
  e.waitUntil(caches.keys().then((keys) => Promise.all(keys.filter((k) => k.startsWith('financez-static-') && k !== CACHE).map((k) => caches.delete(k)))).then(() => self.clients.claim()));
});
self.addEventListener('fetch', (e) => {
  const req = e.request, url = new URL(req.url);
  if (req.method !== 'GET') return;
  if (req.mode === 'navigate') { e.respondWith(fetch(req).catch(() => caches.match('/offline.html'))); return; }
  const local = url.origin === location.origin && FILES.includes(url.pathname);
  const lib = url.origin === 'https://cdn.jsdelivr.net';
  if (!local && !lib) return;
  // Rede primeiro (atualizações aparecem após o deploy); cache se estiver offline.
  e.respondWith(fetch(req).then((res) => {
    if (res.ok) { const copy = res.clone(); caches.open(CACHE).then((c) => c.put(req, copy)); }
    return res;
  }).catch(() => caches.match(req)));
});
