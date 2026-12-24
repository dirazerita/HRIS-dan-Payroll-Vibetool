@props(['judul', 'sub' => null])
<x-kepala :judul="$judul" />
<body class="bg-daun-tua"><div class="mx-auto flex min-h-dvh max-w-[420px] flex-col justify-center px-4 py-8">
  <div class="mb-6 flex items-center gap-3 text-white"><x-logo kelas="size-10" /><span class="text-lg font-bold leading-tight">{{ \App\Models\Pengaturan::ambil('nama_aplikasi') }}</span></div>
  <main class="kartu p-6 sm:p-7"><h1 class="text-2xl">{{ $judul }}</h1>@if ($sub)<p class="mt-1 text-sm text-tinta-2">{{ $sub }}</p>@endif<div class="mt-5"><x-pesan />{{ $slot }}</div></main>
  <footer class="mt-6"><x-merek terang /></footer>
</div></body></html>
