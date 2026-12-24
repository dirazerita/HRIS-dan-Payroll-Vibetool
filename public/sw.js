/* Menyimpan aset dan halaman absen terakhir, supaya absen tetap bisa dibuka tanpa internet. */
const ASET = 'aset-v1';
const PRIBADI = 'pribadi-v1';
self.addEventListener('install', () => self.skipWaiting());
self.addEventListener('activate', (e) => e.waitUntil(caches.keys().then((k) => Promise.all(k.filter((x) => ![ASET, PRIBADI].includes(x)).map((x) => caches.delete(x)))).then(() => self.clients.claim())));
self.addEventListener('fetch', (e) => {
    const u = new URL(e.request.url);
    if (e.request.method !== 'GET' || u.origin !== location.origin) return;
    if (/^\/(build|wajah|ikon)\//.test(u.pathname)) {
        e.respondWith(caches.open(ASET).then(async (c) => (await c.match(e.request)) ?? fetch(e.request).then((r) => { if (r.ok) c.put(e.request, r.clone()); return r; })));
        return;
    }
    if (e.request.mode !== 'navigate') return;
    if (u.pathname === '/masuk') e.waitUntil(caches.delete(PRIBADI)); // keluar akun: hapus halaman tersimpan
    if (u.pathname === '/saya') {
        e.respondWith(fetch(e.request).then(async (r) => { if (r.ok && !r.redirected) (await caches.open(PRIBADI)).put('/saya', r.clone()); return r; })
            .catch(async () => (await caches.match('/saya')) ?? new Response('<!doctype html><meta charset=utf-8><meta name=viewport content="width=device-width"><title>Tidak ada internet</title><body style="font:16px system-ui;padding:2rem"><h1>Tidak ada internet</h1><p>Buka halaman absen sekali saat ada internet, setelah itu absen bisa dilakukan tanpa sambungan.</p>', { headers: { 'Content-Type': 'text/html; charset=utf-8' } })));
    }
});
