import L from 'leaflet';
import 'leaflet/dist/leaflet.css';

const el = document.getElementById('peta');
if (el) {
    const d = JSON.parse(el.dataset.isi);
    const p = L.map(el);
    L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 19, attribution: '&copy; OpenStreetMap' }).addTo(p);
    const semua = [];
    const teks = (...b) => { const x = document.createElement('div'); b.filter(Boolean).forEach((t, i) => { const e = document.createElement(i ? 'div' : 'b'); e.textContent = t; x.append(e); }); return x; };
    const titik = (x, warna, isi) => { semua.push([x.lat, x.lng]); L.circleMarker([x.lat, x.lng], { radius: 8, color: '#fff', weight: 2, fillColor: warna, fillOpacity: 1 }).bindPopup(isi).addTo(p); };
    d.lokasi.forEach((l) => { semua.push([l.lat, l.lng]); L.circle([l.lat, l.lng], { radius: l.radius, color: '#0f6b4f', weight: 2, fillOpacity: 0.08 }).bindPopup(teks(l.nama, `Radius ${l.radius} m`)).addTo(p); });
    d.jejak.forEach((j) => { semua.push(...j.titik); L.polyline(j.titik, { color: '#1f5f8b', weight: 3 }).bindPopup(teks(j.nama, `Terakhir ${j.terakhir}`)).addTo(p); });
    d.absen.forEach((a) => titik(a, a.tanda ? '#b3382c' : '#0f6b4f', teks(a.nama, `Masuk ${a.jam}`)));
    d.kunjungan.forEach((k) => titik(k, '#b86e00', teks(k.nama, k.klien, k.jam)));
    if (semua.length) p.fitBounds(semua, { padding: [40, 40], maxZoom: 16 }); else p.setView([-2.5, 118], 5);
}
