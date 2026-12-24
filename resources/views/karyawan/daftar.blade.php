<x-tata judul="Data karyawan">
<x-slot:aksi>
  @if ($kelola)<details class="relative"><summary class="tombol tombol-2 cursor-pointer list-none [&::-webkit-details-marker]:hidden"><x-ikon nama="unggah" kelas="size-4" />Impor</summary><div class="kartu absolute right-0 z-10 mt-2 w-80 p-4 shadow-lg max-sm:left-0 max-sm:right-auto"><form method="post" action="/m/karyawan/impor" enctype="multipart/form-data" class="space-y-3">@csrf<label class="label" for="bi">Berkas Excel atau CSV</label><input id="bi" type="file" name="berkas_impor" accept=".xlsx,.xls,.csv" required class="isian text-sm"><div class="flex items-center justify-between"><a href="/m/karyawan/templat" class="tombol-teks">Unduh templat</a><button type="submit" class="tombol">Impor</button></div></form></div></details>@endif
  <a href="/m/karyawan/ekspor?{{ http_build_query(request()->query()) }}" class="tombol tombol-2"><x-ikon nama="unduh" kelas="size-4" />Excel</a>
  @if ($kelola)<a href="/m/karyawan/baru?kembali=/karyawan" class="tombol"><x-ikon nama="tambah" kelas="size-4" />Tambah karyawan</a>@endif
</x-slot:aksi>
<form class="mb-4 flex flex-wrap items-end gap-3">
  <div class="min-w-56 flex-1 sm:max-w-xs"><label class="label text-xs" for="c">Cari nama atau NIK</label><input id="c" name="cari" value="{{ request('cari') }}" class="isian"></div>
  @foreach ($m->saring as $s)@php $k = $m->kolom[$s]; $p = $k->tipe === 'relasi' ? \App\Dukungan\Menu::pilihanRelasi($k) : $k->pilihan; @endphp<div class="w-40"><label class="label text-xs" for="s_{{ $s }}">{{ $k->label }}</label><select id="s_{{ $s }}" name="{{ $s }}" class="isian" onchange="this.form.submit()"><option value="">Semua</option>@foreach ($p as $a => $b)<option value="{{ $a }}" @selected((string) request($s, $s === 'status' ? 'aktif' : '') === (string) $a)>{{ $b }}</option>@endforeach</select></div>@endforeach
  <button class="tombol tombol-2">Terapkan</button>
</form>
<div class="kartu overflow-x-auto" tabindex="0">@if ($baris->isEmpty())<x-kosong judul="Tidak ada karyawan yang cocok" isi="Ubah kata kunci atau saringannya." />@else
<table class="tabel"><thead><tr><th scope="col">Nama</th><th scope="col">Jabatan</th><th scope="col">Departemen</th><th scope="col">Status kerja</th><th scope="col">Mulai kerja</th><th scope="col">Status</th></tr></thead><tbody>
@foreach ($baris as $k)<tr><td><a href="/karyawan/{{ $k->id }}" class="flex items-center gap-3"><span class="grid size-9 shrink-0 place-items-center overflow-hidden rounded-full bg-daun-muda text-xs font-bold text-daun-tua">@if ($k->foto)<img src="/berkas/karyawan/{{ $k->id }}/foto" alt="" class="size-full object-cover" loading="lazy">@else{{ inisial($k->nama) }}@endif</span><span><b class="block text-daun hover:underline">{{ $k->nama }}</b><span class="text-tinta-2 angka">{{ $k->nik_karyawan }}</span></span></a></td><td>{{ $k->jabatan?->nama }}</td><td>{{ $k->departemen?->nama }}</td><td>{{ $k->status_kerja }}</td><td class="angka whitespace-nowrap">{{ tgl($k->tanggal_masuk) }}</td><td><x-status :nilai="$k->status" /></td></tr>@endforeach
</tbody></table>@endif</div>
<div class="mt-4 flex flex-wrap items-center justify-between gap-3 text-sm text-tinta-2"><span>{{ angka($baris->total(), 0) }} karyawan</span>{{ $baris->links('halaman') }}</div>
</x-tata>
