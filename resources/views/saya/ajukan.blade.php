<x-saya :judul="\App\Layanan\AlurPengajuan::JENIS[$jenis][1]" kembali="/saya/pengajuan">
@if ($info)<p class="mb-5 rounded-lg bg-laut-muda px-4 py-3 text-sm">{{ $info }}</p>@endif
<form method="post" action="/saya/ajukan/{{ $jenis }}" enctype="multipart/form-data" class="kartu p-5 sm:p-6">@csrf<div class="grid gap-5 sm:grid-cols-2">@foreach ($kolom as $k)<x-isian :k="$k" :m="$x" />@endforeach</div><div class="mt-6 flex gap-2"><button type="submit" class="tombol">Kirim pengajuan</button><a href="/saya/pengajuan" class="tombol tombol-2">Batal</a></div></form>
</x-saya>
