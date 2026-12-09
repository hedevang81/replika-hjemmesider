// REPLIKA Backstage – offline-backup. Gemmer seneste version af scene, PDF-visning og oversigt på enheden,
// så sætlisten kan åbnes uden net (fx efter genindlæsning i en kælder uden dækning).
const C = 'backstage-v4';
const SKIP = /(sync|backup|ical|svar|cron)\.php/;
self.addEventListener('install', e => self.skipWaiting());
self.addEventListener('activate', e => e.waitUntil(caches.keys().then(ks => Promise.all(ks.filter(k => k !== C).map(k => caches.delete(k)))).then(() => self.clients.claim())));

async function store(req, res) {
  if (!res || !res.ok || res.redirected || res.type !== 'basic') return;
  const ct = res.headers.get('content-type') || '';
  if (ct.includes('text/html') && req.mode === 'navigate') {
    // gem ikke login-siden som "seneste version"
    const t = await res.clone().text(); if (t.includes('name="a" value="login"')) return;
  }
  const c = await caches.open(C); await c.put(req.url, res.clone());
}
self.addEventListener('fetch', e => {
  const r = e.request, u = new URL(r.url);
  if (r.method !== 'GET' || u.origin !== location.origin) return;
  const inScope = u.pathname.startsWith('/medlemmer/'), asset = u.pathname.startsWith('/img/') || /\.(png|webp|woff2?)$/.test(u.pathname);
  if (!(inScope || asset) || SKIP.test(u.pathname)) return;
  if (asset) { e.respondWith(caches.match(r.url).then(m => m || fetch(r).then(res => { store(r, res); return res; }))); return; }
  e.respondWith(fetch(r).then(res => { e.waitUntil(store(r, res)); return res; }).catch(async () => {
    const c = await caches.open(C);
    let m = await c.match(r.url); if (m) return m;
    if (/scene\.php/.test(u.pathname)) { m = await c.match(new URL('scene.php?liste=standard', r.url).href); if (m) return m; }
    m = await c.match(new URL('./?t=kom', r.url).href) || await c.match(new URL('./', r.url).href); if (m) return m;
    return new Response('<meta charset="utf-8"><meta name="viewport" content="width=device-width"><body style="background:#000;color:#eee;font-family:system-ui;padding:30px"><h2>Ingen forbindelse</h2><p>Denne side er ikke gemt på enheden endnu. Brug PDF\'en i Bøger, eller prøv igen, når der er net.</p>', { headers: { 'Content-Type': 'text/html; charset=utf-8' } });
  }));
});
self.addEventListener('message', e => {
  const d = e.data || {};
  if (d.clear) e.waitUntil(caches.delete(C));
  if (Array.isArray(d.urls)) e.waitUntil((async () => { for (const url of d.urls) { try { const req = new Request(url, { credentials: 'same-origin', mode: 'same-origin' }); const res = await fetch(req); if (res.ok && !res.redirected) await (await caches.open(C)).put(req.url, res); } catch (x) {} } })());
});

// Push-beskeder: vis notifikationen og åbn Backstage ved tryk
self.addEventListener('push', e => {
  let d = {}; try { d = e.data ? e.data.json() : {}; } catch (x) { d = { title: 'REPLIKA Backstage', body: e.data ? e.data.text() : '' }; }
  const o = { body: d.body || '', icon: 'ikon-192.png', badge: 'ikon-192.png', data: { url: d.url || './?t=kom', svar: d.svar || '' }, tag: d.url || undefined, renotify: true };
  if (d.svar) o.actions = d.pool ? [{ action: 'ja', title: '✓ Byder ind' }, { action: 'nej', title: '✗ Nej tak' }] : [{ action: 'ja', title: '✓ Jeg kan' }, { action: 'nej', title: '✗ Kan ikke' }];   // knapper vises på Android/computer – iPhone åbner svar-siden
  e.waitUntil(self.registration.showNotification(d.title || 'REPLIKA Backstage', o));
});
self.addEventListener('notificationclick', e => {
  const dd = e.notification.data || {};
  if ((e.action === 'ja' || e.action === 'nej') && dd.svar) {   // svar direkte fra knappen
    e.notification.close();
    e.waitUntil(fetch(dd.svar + '&s=' + e.action, { method: 'POST', credentials: 'omit' }).then(r => self.registration.showNotification(r.ok ? 'Tak – dit svar er gemt' : 'Svaret blev ikke gemt', { body: r.ok ? (e.action === 'ja' ? '✓ Ja' : '✗ Nej') : 'Tryk for at svare på siden', icon: 'ikon-192.png', data: { url: dd.svar } })).catch(() => clients.openWindow(dd.svar)));
    return;
  }
  e.notification.close(); const url = new URL(e.notification.data && e.notification.data.url || './?t=kom', self.registration.scope).href;
  e.waitUntil(clients.matchAll({ type: 'window', includeUncontrolled: true }).then(ws => { for (const w of ws) if (w.url.startsWith(self.registration.scope) && 'focus' in w) { w.navigate(url); return w.focus(); } return clients.openWindow(url); }));
});
