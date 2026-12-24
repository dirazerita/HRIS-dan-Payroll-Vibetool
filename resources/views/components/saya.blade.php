@props(['judul', 'sub' => null, 'kembali' => null])
@php
$u = auth()->user(); $kini = request()->path(); $kabar = $u->notifikasi()->whereNull('dibaca_pada')->count(); $tunggu = \App\Dukungan\Menu::jumlahTunggu($u);
$nav = [['/saya', 'beranda', 'Beranda'], ['/saya/kehadiran', 'jam', 'Kehadiran'], ['/saya/pengajuan', 'berkas', 'Pengajuan'], ['/saya/slip', 'uang', 'Slip gaji'], ['/saya/lainnya', 'menu', 'Lainnya']];
@endphp
<x-kepala :judul="$judul">{{ $kepala ?? '' }}</x-kepala>
<body class="pb-20 lg:pb-0">
<header class="tanpa-cetak sticky top-0 z-20 bg-daun-tua text-white"><div class="mx-auto flex h-14 max-w-5xl items-center gap-2 px-4">
  @if ($kembali)<a href="{{ $kembali }}" class="-ml-2 grid size-10 rotate-180 place-items-center" aria-label="Kembali"><x-ikon nama="panah" /></a>@else<x-logo kelas="size-8" />@endif
  <span class="truncate font-bold lg:mr-6">{{ $kembali ? $judul : \App\Models\Pengaturan::ambil('nama_aplikasi') }}</span>
  <nav class="hidden gap-1 lg:flex" aria-label="Menu">@foreach ($nav as [$t, $i, $n])<a href="{{ $t }}" class="nav {{ $kini === ltrim($t, '/') ? 'nav-aktif' : '' }}">{{ $n }}</a>@endforeach</nav>
  <div class="ml-auto flex items-center">
    @if ($tunggu)<a href="/persetujuan" class="nav text-white"><x-ikon nama="centang" kelas="size-5" /><span class="rounded-md bg-[#f2b134] px-1.5 text-xs font-bold text-daun-tua">{{ $tunggu }}</span><span class="sr-only">persetujuan menunggu</span></a>@endif
    @if ($u->pengelola())<a href="/" class="nav hidden sm:flex">Ruang kerja HR</a>@endif
    <a href="/notifikasi" class="relative grid size-10 place-items-center" aria-label="Notifikasi, {{ $kabar }} belum dibaca"><x-ikon nama="lonceng" />@if ($kabar)<span class="absolute right-1 top-1 min-w-4 rounded-full bg-[#f2b134] px-1 text-center text-[10px] font-bold leading-4 text-daun-tua">{{ min($kabar, 99) }}</span>@endif</a>
  </div></div></header>
<main id="isi" class="mx-auto max-w-5xl px-4 py-5 lg:py-8">
  @unless ($attributes->has('polos'))<div class="mb-5"><h1 class="{{ $kembali ? 'max-lg:sr-only' : '' }}">{{ $judul }}</h1>@if ($sub)<p class="mt-1 text-sm text-tinta-2">{{ $sub }}</p>@endif</div>@endunless
  <x-pesan />
  {{ $slot }}
  <footer class="mt-10"><x-merek /></footer>
</main>
<nav class="tanpa-cetak fixed inset-x-0 bottom-0 z-20 grid grid-cols-5 border-t border-garis bg-kertas pb-[env(safe-area-inset-bottom)] lg:hidden" aria-label="Menu bawah">
  @foreach ($nav as [$t, $i, $n])<a href="{{ $t }}" class="flex min-h-14 flex-col items-center justify-center gap-0.5 text-[11px] font-semibold {{ $kini === ltrim($t, '/') || ($t !== '/saya' && str_starts_with($kini, ltrim($t, '/'))) ? 'text-daun' : 'text-tinta-2' }}"><x-ikon :nama="$i" />{{ $n }}</a>@endforeach
</nav>
</body></html>
