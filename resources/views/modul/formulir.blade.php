<x-tata :judul="($x->exists ? 'Ubah ' : 'Tambah ').$m->satuan" :sub="$m->bantuan ?: null" lebar="max-w-5xl">
@php $isi = array_filter($m->kolom, fn ($k) => ! isset($k->opsi['terkunci'])); $bagian = $m->bagian ?: ['' => array_keys($isi)]; $kustom = $m->kunci === 'karyawan' ? \App\Modul\Modul::kustom('karyawan') : []; @endphp
<form method="post" action="/m/{{ $m->kunci }}{{ $x->exists ? '/'.$x->id : '' }}" enctype="multipart/form-data" class="space-y-5">@csrf @if ($x->exists) @method('put') @endif
<input type="hidden" name="kembali" value="{{ old('kembali', $kembali) }}">
@foreach ($bagian as $j => $nama)
<section class="kartu p-5 sm:p-6">@if ($j)<h2 class="mb-4">{{ $j }}</h2>@endif<div class="grid gap-x-6 gap-y-5 sm:grid-cols-2">@foreach ($nama as $n)@isset($isi[$n])<x-isian :k="$isi[$n]" :m="$x" />@endisset @endforeach</div></section>
@endforeach
@if ($kustom)<section class="kartu p-5 sm:p-6"><h2 class="mb-4">Kolom tambahan</h2><div class="grid gap-x-6 gap-y-5 sm:grid-cols-2">@foreach ($kustom as $k)<x-isian :k="$k" :nilai="$x->kustom[$k->nama] ?? null" awalan="kustom" />@endforeach</div></section>@endif
<div class="flex flex-wrap gap-3"><button type="submit" class="tombol">Simpan</button><a href="{{ old('kembali', $kembali) }}" class="tombol tombol-2">Batal</a></div>
</form>
</x-tata>
