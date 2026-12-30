/* Service worker ChapTarif : cache des ressources statiques, réseau d'abord pour les pages */
const CACHE = 'chaptarif-v75';
const ASSETS = ['/assets/css/app.css?v=131', '/assets/css/polish.css?v=9', '/assets/js/app.js?v=20', '/assets/js/polish.js?v=1', '/assets/img/logo.svg', '/manifest.webmanifest'];
self.addEventListener('install', e => { e.waitUntil(caches.open(CACHE).then(c => c.addAll(ASSETS))); self.skipWaiting(); });
self.addEventListener('activate', e => { e.waitUntil(caches.keys().then(k => Promise.all(k.filter(x => x !== CACHE).map(x => caches.delete(x))))); self.clients.claim(); });
self.addEventListener('fetch', e => {
  const u = new URL(e.request.url);
  if (e.request.method !== 'GET' || u.origin !== location.origin || u.pathname.startsWith('/admin')) return;
  if (u.pathname.startsWith('/assets/')) {
    // Stale-while-revalidate : sert le cache immédiatement (rapide) mais revérifie
    // toujours le réseau en arrière-plan et met à jour le cache, pour qu'une mise à
    // jour du site se propage automatiquement sans rester bloquée en cache.
    e.respondWith(caches.open(CACHE).then(async c => {
      const cached = await c.match(e.request);
      const network = fetch(e.request).then(res => { c.put(e.request, res.clone()); return res; }).catch(() => cached);
      return cached || network;
    }));
  }
});

// Notifications push : le signal arrive sans contenu, on lit l'alerte dans ChapTarif puis on l'affiche.
self.addEventListener('push', e => {
  e.waitUntil((async () => {
    let n = null;
    try { const r = await fetch('/api/notifications?a=latest', { credentials: 'same-origin', cache: 'no-store' }); if (r.ok) n = (await r.json()).n; } catch (x) {}
    const title = n && n.title ? n.title : 'ChapTarif';
    await self.registration.showNotification(title, {
      body: n && n.body ? n.body : 'Vous avez une nouvelle alerte.', icon: '/assets/img/icon-192.png', badge: '/assets/img/badge-96.png',
      tag: 'ct-' + (n ? n.id : Date.now()), data: { url: (n && n.url) || '/espace-prestataire?vue=notifications' }
    });
  })());
});
self.addEventListener('notificationclick', e => {
  e.notification.close();
  const url = (e.notification.data && e.notification.data.url) || '/espace-prestataire';
  e.waitUntil(self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then(cs => {
    for (const c of cs) { if ('focus' in c) { c.navigate(url); return c.focus(); } }
    return self.clients.openWindow(url);
  }));
});
