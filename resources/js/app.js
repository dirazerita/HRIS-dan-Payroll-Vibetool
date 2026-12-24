import Alpine from 'alpinejs';

window.Alpine = Alpine;
const csrf = () => document.querySelector('meta[name=csrf-token]')?.content;

/* ---------- Antrean absen luring (IndexedDB) ---------- */
const bukaDb = () => new Promise((ya, tidak) => {
    const r = indexedDB.open('hris-vibetool', 1);
    r.onupgradeneeded = () => r.result.createObjectStore('absen', { keyPath: 'kunci_unik' });
    r.onsuccess = () => ya(r.result);
    r.onerror = () => tidak(r.error);
});
const dbSemua = async () => { const db = await bukaDb(); return new Promise((ya) => { const q = db.transaction('absen').objectStore('absen').getAll(); q.onsuccess = () => ya(q.result); }); };
const dbTulis = async (cara, nilai) => { const db = await bukaDb(); return new Promise((ya) => { const t = db.transaction('absen', 'readwrite'); t.objectStore('absen')[cara](nilai); t.oncomplete = ya; }); };

const kirimAbsen = async (data) => {
    const r = await fetch('/saya/absen', { method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf() }, body: JSON.stringify(data) });
    const isi = await r.json().catch(() => ({}));
    if (r.status === 419 || r.status === 401) throw Object.assign(new Error('Sesi habis. Muat ulang halaman lalu masuk lagi.'), { sesi: true });
    if (!r.ok) throw Object.assign(new Error(Object.values(isi.errors ?? {})[0]?.[0] ?? isi.message ?? 'Server tidak bisa memproses absen.'), { ditolak: true });
    return isi;
};

Alpine.data('absen', (atur) => ({
    ...atur, kamera: null, gambar: null, lokasi: null, pesan: '', galat: '', sibuk: false, antre: 0, mode: 'kantor', wajah: null, langkah: '', luring: !navigator.onLine, jam: '',
    async init() {
        const detak = () => { this.jam = new Intl.DateTimeFormat('id-ID', { hour: '2-digit', minute: '2-digit', second: '2-digit', timeZone: this.zona }).format(new Date()); };
        detak(); setInterval(detak, 1000);
        addEventListener('online', () => { this.luring = false; this.kirimAntrean(); });
        addEventListener('offline', () => { this.luring = true; if (this.foto && !this.kamera) this.nyalakanKamera(); });
        this.antre = (await dbSemua().catch(() => [])).length;
        if (this.antre && navigator.onLine) await this.kirimAntrean();
        if (this.lengkap && navigator.onLine) return;
        this.cariLokasi();
        if (this.foto) this.nyalakanKamera();
    },
    cariLokasi() {
        if (!navigator.geolocation) { this.lokasi = { galat: 'Perangkat ini tidak punya layanan lokasi.' }; return; }
        this.lokasi = null;
        navigator.geolocation.getCurrentPosition(
            (p) => { this.lokasi = { lintang: p.coords.latitude, bujur: p.coords.longitude, akurasi: Math.round(p.coords.accuracy) }; },
            (e) => { this.lokasi = { galat: e.code === 1 ? 'Izin lokasi ditolak. Buka pengaturan situs di browser lalu izinkan lokasi.' : 'Lokasi belum terbaca. Coba di tempat yang lebih terbuka.' }; },
            { enableHighAccuracy: true, timeout: 20000, maximumAge: 15000 });
    },
    async nyalakanKamera() {
        try {
            this.kamera = await navigator.mediaDevices.getUserMedia({ video: { facingMode: 'user', width: 640, height: 480 }, audio: false });
            this.$refs.video.srcObject = this.kamera;
        } catch { this.galat = 'Kamera tidak bisa dibuka. Izinkan akses kamera untuk halaman ini.'; }
    },
    potret() {
        const v = this.$refs.video;
        if (!v?.videoWidth) return null;
        const c = document.createElement('canvas'); c.width = 480; c.height = Math.round(480 * v.videoHeight / v.videoWidth);
        c.getContext('2d').drawImage(v, 0, 0, c.width, c.height);
        return c.toDataURL('image/jpeg', 0.7);
    },
    async tekan(jenis) {
        this.galat = this.pesan = ''; this.sibuk = true;
        try {
            const foto = this.foto ? this.potret() : null;
            if (this.foto && !foto) throw new Error('Foto belum siap. Tunggu gambar kamera muncul.');
            let sidik = null;
            if (this.cekWajah && window.periksaWajah) sidik = await window.periksaWajah(this.$refs.video, (t) => { this.langkah = t; }).catch((e) => { if (navigator.onLine) throw e; return null; });
            const data = { jenis, mode: this.mode, waktu: new Date().toISOString(), foto, sidik, kunci_unik: crypto.randomUUID?.() ?? String(Date.now()) + Math.random(), ...(this.lokasi?.lintang ? this.lokasi : {}) };
            if (!navigator.onLine) { await this.simpanLuring(data); return; }
            try { const r = await kirimAbsen(data); this.pesan = r.pesan; setTimeout(() => location.reload(), 1200); }
            catch (e) { if (e.ditolak || e.sesi) throw e; await this.simpanLuring(data); }
        } catch (e) { this.galat = e.message; } finally { this.sibuk = false; this.langkah = ''; }
    },
    async simpanLuring(data) {
        await dbTulis('put', { ...data, luring: true });
        this.antre++; this.pesan = 'Tidak ada internet. Absen disimpan di HP dan dikirim otomatis saat tersambung.';
    },
    async kirimAntrean() {
        for (const d of await dbSemua()) {
            try { await kirimAbsen(d); await dbTulis('delete', d.kunci_unik); this.antre--; }
            catch (e) { if (e.ditolak) { await dbTulis('delete', d.kunci_unik); this.antre--; this.galat = 'Absen luring ditolak: ' + e.message; } else break; }
        }
        if (!this.antre && !this.galat) { this.pesan = 'Semua absen luring sudah terkirim.'; setTimeout(() => location.reload(), 1500); }
    },
}));

Alpine.data('baris', (awal, kosong) => ({
    isi: awal?.length ? awal : [{ ...kosong }],
    tambah() { this.isi.push({ ...kosong }); },
    hapus(i) { this.isi.splice(i, 1); if (!this.isi.length) this.tambah(); },
    naik(i) { if (i > 0) { const [x] = this.isi.splice(i, 1); this.isi.splice(i - 1, 0, x); } },
}));

Alpine.data('bacaStruk', () => ({
    sibuk: false, pesan: '',
    async baca() {
        const f = this.$root.closest('form'); const b = f.elements.struk?.files[0];
        if (!b) { this.pesan = 'Pilih foto struknya dulu.'; return; }
        this.sibuk = true; this.pesan = '';
        const d = new FormData(); d.append('struk', b);
        try {
            const r = await fetch('/saya/klaim/baca', { method: 'POST', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf() }, body: d });
            const j = await r.json();
            if (!r.ok) throw new Error(Object.values(j.errors ?? {})[0]?.[0] ?? j.message);
            Object.entries(j).forEach(([n, v]) => { if (f.elements[n]) f.elements[n].value = v; });
            this.pesan = 'Isian sudah diisi dari struk. Periksa dulu sebelum mengirim.';
        } catch (e) { this.pesan = e.message || 'Struk belum bisa dibaca. Isi sendiri formulirnya.'; } finally { this.sibuk = false; }
    },
}));

Alpine.data('ttd', () => ({
    ada: false, tekan: false,
    init() { const c = this.$refs.kanvas; const k = devicePixelRatio || 1; c.width = c.clientWidth * k; c.height = c.clientHeight * k; const x = c.getContext('2d'); x.scale(k, k); x.lineWidth = 2.2; x.lineCap = 'round'; x.strokeStyle = '#16231d'; this.x = x; },
    titik(e) { const r = this.$refs.kanvas.getBoundingClientRect(); return [e.clientX - r.left, e.clientY - r.top]; },
    mulai(e) { this.tekan = true; this.x.beginPath(); this.x.moveTo(...this.titik(e)); },
    gerak(e) { if (!this.tekan) return; this.x.lineTo(...this.titik(e)); this.x.stroke(); this.ada = true; },
    selesai() { this.tekan = false; this.$refs.nilai.value = this.ada ? this.$refs.kanvas.toDataURL('image/png') : ''; },
    ulang() { this.x.clearRect(0, 0, 9999, 9999); this.ada = false; this.$refs.nilai.value = ''; },
}));

Alpine.data('papan', (alamat) => ({
    seret: null,
    async jatuh(tahap, el) {
        const k = document.querySelector(`[data-kartu="${this.seret}"]`); if (!k) return;
        el.querySelector('[data-daftar]').append(k);
        const r = await fetch(alamat.replace('ID', this.seret), { method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf() }, body: JSON.stringify({ tahap }) });
        if (!r.ok) { alert((await r.json().catch(() => ({}))).message ?? 'Gagal memindahkan.'); location.reload(); }
        this.seret = null;
    },
}));

document.addEventListener('submit', (e) => {
    const f = e.target;
    if (f.dataset.yakin && !confirm(f.dataset.yakin)) { e.preventDefault(); return; }
    const b = f.querySelector('button[type=submit]:not([name])');
    if (b && !f.dataset.unduh) setTimeout(() => { b.disabled = true; }, 0);
});
addEventListener('pageshow', (e) => { if (e.persisted) document.querySelectorAll('button[type=submit]').forEach((b) => { b.disabled = false; }); });

if ('serviceWorker' in navigator && location.protocol === 'https:') navigator.serviceWorker.register('/sw.js').catch(() => {});
Alpine.start();
