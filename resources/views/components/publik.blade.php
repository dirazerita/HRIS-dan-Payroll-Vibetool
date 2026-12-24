@props(['judul', 'lebar' => 'max-w-3xl'])
<x-kepala :judul="$judul">{{ $kepala ?? '' }}</x-kepala>
<body><div class="mx-auto flex min-h-dvh {{ $lebar }} flex-col px-4 py-6 sm:py-10">
  <a href="/karier" class="mb-8 flex items-center gap-2.5 font-bold"><x-logo />{{ \App\Models\Pengaturan::ambil('nama_aplikasi') }}</a>
  <main class="flex-1"><h1 class="mb-5">{{ $judul }}</h1><x-pesan />{{ $slot }}</main>
  <footer class="mt-12"><x-merek /></footer>
</div></body></html>
