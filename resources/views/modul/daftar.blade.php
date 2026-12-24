<x-tata :judul="$m->judul" :sub="$m->bantuan ?: null">
<x-slot:aksi>
  @if ($kelola && $m->bolehTambah)
    <details class="relative"><summary class="tombol tombol-2 cursor-pointer list-none [&::-webkit-details-marker]:hidden"><x-ikon nama="unggah" kelas="size-4" />Impor</summary>
      <div class="kartu absolute right-0 z-10 mt-2 w-80 p-4 shadow-lg max-sm:right-auto max-sm:left-0"><form method="post" action="/m/{{ $m->kunci }}/impor" enctype="multipart/form-data" class="space-y-3">@csrf
        <label class="label" for="berkas_impor">Berkas Excel atau CSV</label><input id="berkas_impor" type="file" name="berkas_impor" accept=".xlsx,.xls,.csv" required class="isian text-sm">
        <div class="flex items-center justify-between"><a href="/m/{{ $m->kunci }}/templat" class="tombol-teks">Unduh templat</a><button type="submit" class="tombol">Impor</button></div></form></div></details>
  @endif
  <a href="/m/{{ $m->kunci }}/ekspor?{{ http_build_query(request()->query()) }}" class="tombol tombol-2"><x-ikon nama="unduh" kelas="size-4" />Excel</a>
  @if ($kelola && $m->bolehTambah)<a href="/m/{{ $m->kunci }}/baru" class="tombol"><x-ikon nama="tambah" kelas="size-4" />Tambah {{ $m->satuan }}</a>@endif
</x-slot:aksi>
<form class="mb-4 flex flex-wrap items-end gap-3" method="get">
  @if ($m->cari)<div class="min-w-52 flex-1 sm:max-w-xs"><label class="label text-xs" for="s_cari">Cari</label><input id="s_cari" name="cari" value="{{ request('cari') }}" class="isian"></div>@endif
  @foreach ($m->saring as $s)@php $k = $m->kolom[$s]; $p = $k->tipe === 'relasi' ? \App\Dukungan\Menu::pilihanRelasi($k) : ($k->tipe === 'ya' ? [1 => 'Ya', 0 => 'Tidak'] : $k->pilihan); @endphp
    <div class="w-40 max-w-full"><label class="label text-xs" for="s_{{ $s }}">{{ $k->label }}</label><select id="s_{{ $s }}" name="{{ $s }}" class="isian" onchange="this.form.submit()"><option value="">Semua</option>@foreach ($p as $a => $b)<option value="{{ $a }}" @selected(request($s) !== null && request($s) !== '' && (string) request($s) === (string) $a)>{{ $b }}</option>@endforeach</select></div>@endforeach
  @if ($m->kolomTanggal())<div><label class="label text-xs" for="s_dari">Dari</label><input id="s_dari" type="date" name="dari" value="{{ request('dari') }}" class="isian"></div><div><label class="label text-xs" for="s_sampai">Sampai</label><input id="s_sampai" type="date" name="sampai" value="{{ request('sampai') }}" class="isian"></div>@endif
  <button class="tombol tombol-2">Terapkan</button>
  @if (array_filter(request()->except('page', 'urut'), fn ($v) => $v !== null && $v !== ''))<a href="/m/{{ $m->kunci }}" class="tombol-teks min-h-10">Hapus saringan</a>@endif
</form>
<div class="kartu overflow-x-auto" tabindex="0">
@if ($baris->isEmpty())
  <x-kosong :judul="request()->query() ? 'Tidak ada yang cocok' : 'Belum ada '.$m->satuan" :isi="request()->query() ? 'Ubah kata kunci atau saringannya.' : null">@if ($kelola && $m->bolehTambah && ! request()->query())<a class="tombol" href="/m/{{ $m->kunci }}/baru">Tambah {{ $m->satuan }}</a>@endif</x-kosong>
@else
<table class="tabel"><thead><tr>
@foreach ($m->daftar as $d)@php $k = $m->kolom[$d]; $urut = request('urut', $m->urut); @endphp
  <th scope="col" class="{{ $k->berupaAngka() ? 'kanan' : '' }}">@if ($k->tipe === 'relasi'){{ $k->label }}@else<a href="{{ request()->fullUrlWithQuery(['urut' => $urut === $d ? '-'.$d : $d, 'page' => null]) }}" class="hover:text-tinta">{{ $k->label }}{!! ltrim($urut, '-') === $d ? ($urut[0] === '-' ? ' ↓' : ' ↑') : '' !!}</a>@endif</th>@endforeach
</tr></thead><tbody>
@foreach ($baris as $x)<tr>
@foreach ($m->daftar as $i => $d)@php $k = $m->kolom[$d]; $t = $k->teks($x); @endphp
  <td class="{{ $k->berupaAngka() ? 'kanan whitespace-nowrap' : (in_array($k->tipe, ['tanggal', 'waktu', 'jam']) ? 'whitespace-nowrap angka' : 'max-w-xs') }}">
  @if ($i === 0)<a href="{{ $m->kunci === 'karyawan' ? '/karyawan/'.$x->id : '/m/'.$m->kunci.'/'.$x->id }}" class="font-semibold text-daun hover:underline underline-offset-4">{{ $t !== '' ? \Illuminate\Support\Str::limit($t, 70) : 'Lihat' }}</a>
  @elseif ($d === 'status' || in_array($d, ['tingkat', 'prioritas', 'kesiapan']))<x-status :nilai="$x->$d" :label="$t" />
  @elseif ($k->tipe === 'ya')@if ($x->$d)<x-ikon nama="centang" kelas="size-4 text-daun" /><span class="sr-only">Ya</span>@else<span class="sr-only">Tidak</span>@endif
  @elseif ($k->tipe === 'warna')<span class="inline-block size-4 rounded" style="background: {{ preg_match('/^#[0-9a-f]{6}$/i', $t) ? $t : '#ccc' }}"></span>
  @else{{ \Illuminate\Support\Str::limit($t, 90) }}@endif</td>@endforeach
</tr>@endforeach
</tbody></table>@endif
</div>
<div class="mt-4 flex flex-wrap items-center justify-between gap-3 text-sm text-tinta-2"><span>{{ angka($baris->total(), 0) }} {{ $m->satuan }}</span>{{ $baris->links('halaman') }}</div>
</x-tata>
