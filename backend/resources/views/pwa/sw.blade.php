{{-- Customer app (PWA) service worker — v1.31.0. Blade শুধু নাম/ভার্সন বসায়; বাকিটা সাধারণ JS। --}}
const CACHE = 'shop-{{ $version }}';
const NAME = @json($name);
const ICON = '/pwa-icon-192.png';
const OFFLINE = '/offline';
// এসব পাথ কখনো cache থেকে নয় (অ্যাডমিন, API, পেমেন্ট)
const SKIP = /^\/(api|admin|vendor|marketplace|livewire|filament|payments|sanctum|storage)(\/|$)/;

self.addEventListener('install', (e) => {
  e.waitUntil(caches.open(CACHE).then((c) => c.addAll([new Request(OFFLINE, { cache: 'reload' }), ICON])).then(() => self.skipWaiting()));
});

self.addEventListener('activate', (e) => {
  e.waitUntil(caches.keys().then((keys) => Promise.all(keys.filter((k) => k !== CACHE).map((k) => caches.delete(k)))).then(() => self.clients.claim()));
});

self.addEventListener('fetch', (e) => {
  const req = e.request;
  if (req.method !== 'GET') return;
  const url = new URL(req.url);
  if (url.origin !== self.location.origin || SKIP.test(url.pathname)) return;
  // build-এর ফাইলের নামে hash থাকে — একবার আনলে আর বদলায় না
  if (url.pathname.startsWith('/app/assets/') || url.pathname === ICON) {
    e.respondWith(caches.open(CACHE).then((c) => c.match(req).then((hit) => hit || fetch(req).then((res) => {
      if (res.ok) c.put(req, res.clone());
      return res;
    }))));
    return;
  }
  // পাতা: সবসময় নেট থেকে (দাম/স্টক যেন পুরনো না দেখায়), নেট না থাকলে অফলাইন পাতা
  if (req.mode === 'navigate') {
    e.respondWith(fetch(req).catch(() => caches.match(OFFLINE)));
  }
});

async function sha256(text) {
  const buf = await crypto.subtle.digest('SHA-256', new TextEncoder().encode(text));
  return Array.from(new Uint8Array(buf)).map((b) => b.toString(16).padStart(2, '0')).join('');
}

// push-এ লেখা থাকে না — নিজের ঠিকানার hash দিয়ে বার্তা আনা হয়
self.addEventListener('push', (e) => {
  e.waitUntil((async () => {
    let msgs = [];
    try {
      const sub = await self.registration.pushManager.getSubscription();
      if (sub) {
        const res = await fetch('/api/push/inbox?h=' + (await sha256(sub.endpoint)), { credentials: 'omit', cache: 'no-store' });
        if (res.ok) msgs = (await res.json()).messages || [];
      }
    } catch (err) { /* নেট সমস্যা — নিচে সাধারণ নোটিফিকেশন */ }
    if (!msgs.length) msgs = [{ title: NAME, body: '', url: '/' }];
    await Promise.all(msgs.map((m, i) => self.registration.showNotification(m.title || NAME, {
      body: m.body || '', icon: ICON, badge: ICON, data: { url: m.url || '/' }, tag: 'msg-' + Date.now() + '-' + i,
    })));
  })());
});

self.addEventListener('notificationclick', (e) => {
  e.notification.close();
  const target = new URL((e.notification.data && e.notification.data.url) || '/', self.location.origin);
  if (target.origin !== self.location.origin) return; // শুধু নিজের সাইটের পাতা
  e.waitUntil(self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then((list) => {
    for (const c of list) {
      if (c.url.startsWith(self.location.origin) && 'focus' in c) {
        c.navigate(target.href);
        return c.focus();
      }
    }
    return self.clients.openWindow(target.href);
  }));
});
