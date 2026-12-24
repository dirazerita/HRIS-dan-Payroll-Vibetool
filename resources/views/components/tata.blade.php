@props(['judul', 'sub' => null, 'lebar' => 'max-w-[1360px]'])
@php
$u = auth()->user();
$kini = request()->path();
$menu = \App\Dukungan\Menu::untuk($u);
$tunggu = \App\Dukungan\Menu::jumlahTunggu($u);
$kabar = $u->notifikasi()->whereNull('dibaca_pada')->count();
@endphp
<x-kepala :judul="$judul">{{ $kepala ?? '' }}</x-kepala>
<body x-data="{ menu: false }">
<a href="#isi" class="sr-only focus:not-sr-only focus:fixed focus:left-3 focus:top-3 focus:z-50 tombol">Langsung ke isi</a>
<div class="lg:grid lg:grid-cols-[256px_minmax(0,1fr)] min-h-dvh">
  <div x-cloak x-show="menu" @click="menu = false" class="fixed inset-0 z-30 bg-tinta/50 lg:hidden"></div>
  <aside class="tanpa-cetak fixed inset-y-0 left-0 z-40 w-[272px] -translate-x-full overflow-y-auto bg-daun-tua p-3 transition-transform lg:sticky lg:top-0 lg:h-dvh lg:w-auto lg:translate-x-0" :class="menu && '!translate-x-0'" @keydown.escape.window="menu = false">
    <a href="/" class="flex items-center gap-2.5 px-2 py-2 text-white"><x-logo /><span class="font-bold leading-tight">{{ \App\Models\Pengaturan::ambil('nama_aplikasi') }}</span></a>
    <nav class="mt-3 space-y-1" aria-label="Menu utama">
      <a href="/" class="nav {{ $kini === '/' ? 'nav-aktif' : '' }}"><x-ikon nama="beranda" kelas="size-[18px]" />Beranda</a>
      <a href="/persetujuan" class="nav {{ $kini === 'persetujuan' ? 'nav-aktif' : '' }}"><x-ikon nama="centang" kelas="size-[18px]" />Persetujuan @if ($tunggu)<span class="ml-auto rounded-md bg-[#f2b134] px-1.5 text-xs font-bold text-daun-tua">{{ $tunggu }}</span>@endif</a>
      @foreach ($menu as $g => $isi)
        @php $buka = collect($isi['isi'])->contains(fn ($m) => $kini === ltrim($m[0], '/') || str_starts_with($kini, ltrim($m[0], '/').'/')); @endphp
        <details class="group" {{ $buka ? 'open' : '' }}>
          <summary class="nav cursor-pointer list-none [&::-webkit-details-marker]:hidden"><x-ikon :nama="$isi['ikon']" kelas="size-[18px]" />{{ $g }}<x-ikon nama="bawah" kelas="ml-auto size-4 opacity-60 transition-transform group-open:rotate-180" /></summary>
          <div class="my-1 ml-[21px] space-y-0.5 border-l border-white/15 pl-2">
            @foreach ($isi['isi'] as [$t, $n])<a href="{{ $t }}" class="nav min-h-8 {{ $kini === ltrim($t, '/') || str_starts_with($kini, ltrim($t, '/').'/') ? 'nav-aktif' : '' }}">{{ $n }}</a>@endforeach
          </div>
        </details>
      @endforeach
      @if ($u->karyawan_id)<a href="/saya" class="nav mt-3 border border-white/20"><x-ikon nama="orang" kelas="size-[18px]" />Halaman karyawan saya</a>@endif
    </nav>
  </aside>
  <div class="flex min-w-0 flex-col">
    <header class="tanpa-cetak sticky top-0 z-20 flex h-14 items-center gap-2 border-b border-garis bg-latar/95 px-4 backdrop-blur lg:px-8">
      <button type="button" class="-ml-2 grid size-10 place-items-center lg:hidden" @click="menu = true" aria-label="Buka menu"><x-ikon nama="menu" /></button>
      <form action="/cari" class="relative max-w-md flex-1"><label class="sr-only" for="cari-semua">Cari</label><x-ikon nama="cari" kelas="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-tinta-3" /><input id="cari-semua" name="q" value="{{ request()->is('cari') ? request('q') : '' }}" placeholder="Cari karyawan atau menu" class="isian min-h-9 py-1 pl-9 text-sm"></form>
      <a href="/notifikasi" class="relative ml-auto grid size-10 place-items-center rounded-lg hover:bg-garis" aria-label="Notifikasi, {{ $kabar }} belum dibaca"><x-ikon nama="lonceng" />@if ($kabar)<span class="absolute right-1 top-1 min-w-4 rounded-full bg-bata px-1 text-center text-[10px] font-bold leading-4 text-white">{{ min($kabar, 99) }}</span>@endif</a>
      <details class="relative"><summary class="flex cursor-pointer list-none items-center gap-2 rounded-lg p-1 hover:bg-garis [&::-webkit-details-marker]:hidden"><span class="grid size-8 place-items-center rounded-full bg-daun text-xs font-bold text-white">{{ inisial($u->nama) }}</span><span class="hidden text-left text-sm leading-tight sm:block"><b class="block">{{ $u->nama }}</b><span class="text-xs text-tinta-2">{{ $u->peran->nama }}</span></span></summary>
        <div class="kartu absolute right-0 mt-2 w-56 p-1.5 shadow-lg"><a class="block rounded-md px-3 py-2 text-sm hover:bg-latar" href="/akun">Akun dan keamanan</a><form method="post" action="/keluar">@csrf<button class="w-full rounded-md px-3 py-2 text-left text-sm hover:bg-latar">Keluar</button></form></div></details>
    </header>
    <main id="isi" class="w-full {{ $lebar }} flex-1 px-4 py-6 lg:px-8 lg:py-8">
      <div class="mb-6 flex flex-wrap items-end justify-between gap-x-6 gap-y-3"><div class="min-w-0"><h1>{{ $judul }}</h1>@if ($sub)<p class="mt-1 max-w-[72ch] text-sm text-tinta-2">{{ $sub }}</p>@endif</div><div class="tanpa-cetak flex flex-wrap gap-2">{{ $aksi ?? '' }}</div></div>
      <x-pesan />
      {{ $slot }}
    </main>
    <footer class="px-4 pb-6 lg:px-8"><x-merek /></footer>
  </div>
</div>
</body></html>
