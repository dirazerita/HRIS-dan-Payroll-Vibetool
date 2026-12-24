{{-- Dibuka di dalam aplikasi Android. Kamera dan pencocokan berjalan di HP; hasilnya diserahkan ke aplikasi, bukan ke server ini. --}}
<x-kepala judul="Cocokkan wajah">@vite('resources/js/wajah.js')</x-kepala>
<body class="bg-tinta text-white"><main class="mx-auto flex min-h-dvh max-w-lg flex-col justify-center gap-4 p-5" x-data="{ langkah: 'Menyalakan kamera', galat: '',
 async init() { this.galat = ''; try { const a = await navigator.mediaDevices.getUserMedia({ video: { facingMode: 'user', width: 640, height: 480 } }).catch(() => { throw new Error('Kamera tidak bisa dibuka. Izinkan akses kamera untuk aplikasi ini.'); }); const v = this.$refs.video; v.srcObject = a; await v.play(); const sidik = await window.periksaWajah(v, t => this.langkah = t); const c = document.createElement('canvas'); c.width = 480; c.height = Math.round(480 * v.videoHeight / v.videoWidth); c.getContext('2d').drawImage(v, 0, 0, c.width, c.height); a.getTracks().forEach(t => t.stop()); window.HP?.hasil(JSON.stringify({ sidik, foto: c.toDataURL('image/jpeg', 0.7) })); this.langkah = 'Wajah terbaca'; } catch (e) { this.galat = e.message; } } }">
<h1 class="text-xl">Cocokkan wajah</h1>
<video x-ref="video" playsinline muted class="aspect-[4/3] w-full -scale-x-100 rounded-xl bg-black object-cover"></video>
<p x-show="!galat" x-text="langkah" role="status" class="text-center text-lg font-semibold"></p>
<div x-show="galat" x-cloak class="space-y-3 text-center"><p x-text="galat" role="alert" class="font-semibold"></p><button type="button" class="tombol" @click="location.reload()">Coba lagi</button></div>
</main></body></html>
