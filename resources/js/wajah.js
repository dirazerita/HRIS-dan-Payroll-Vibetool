/* Pencocokan wajah berjalan di perangkat. Yang dikirim ke server hanya 128 angka ciri wajah. */
const skrip = () => new Promise((ya, tidak) => {
    if (window.faceapi) return ya();
    const s = document.createElement('script'); s.src = '/wajah/face-api.js'; s.onload = ya; s.onerror = () => tidak(new Error('Pustaka wajah gagal dimuat.')); document.head.append(s);
});
let siap;
const muat = () => (siap ??= skrip().then(() => Promise.all([
    faceapi.nets.tinyFaceDetector.loadFromUri('/wajah/model'), faceapi.nets.faceLandmark68Net.loadFromUri('/wajah/model'), faceapi.nets.faceRecognitionNet.loadFromUri('/wajah/model')])));
const lihat = (v) => faceapi.detectSingleFace(v, new faceapi.TinyFaceDetectorOptions({ inputSize: 320, scoreThreshold: 0.5 })).withFaceLandmarks();
const jarak = (a, b) => Math.hypot(a.x - b.x, a.y - b.y);
/* Arah wajah: perbandingan jarak hidung ke tepi kiri dan kanan rahang. */
const arah = (l) => { const p = l.positions; const k = jarak(p[30], p[0]); const n = jarak(p[30], p[16]); return (k - n) / (k + n); };

window.periksaWajah = async (video, kabari = () => {}) => {
    kabari('Menyiapkan pemeriksaan wajah'); await muat();
    kabari('Lihat lurus ke kamera');
    let lurus = null; const batas = Date.now() + 20000;
    while (Date.now() < batas) {
        const h = await lihat(video);
        if (h && !lurus && Math.abs(arah(h.landmarks)) < 0.14) { lurus = await faceapi.detectSingleFace(video, new faceapi.TinyFaceDetectorOptions({ inputSize: 320 })).withFaceLandmarks().withFaceDescriptor(); kabari('Sekarang tengok sedikit ke kiri atau kanan'); }
        else if (h && lurus && Math.abs(arah(h.landmarks)) > 0.24) return Array.from(lurus.descriptor);
        await new Promise((r) => setTimeout(r, 120));
    }
    throw new Error(lurus ? 'Gerakan tengok belum terbaca. Coba lagi.' : 'Wajah belum terlihat. Cari tempat yang lebih terang.');
};
