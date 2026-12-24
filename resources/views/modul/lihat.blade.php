@php $utama = $m->kolom[$m->daftar[0]]->teks($x) ?: ucfirst($m->satuan).' #'.$x->id; @endphp
<x-tata :judul="\Illuminate\Support\Str::limit($utama, 80)" :sub="ucfirst($m->satuan)" lebar="max-w-5xl">
<x-slot:aksi>
  <a href="/m/{{ $m->kunci }}" class="tombol tombol-2">Semua {{ $m->satuan }}</a>
  @if ($kelola)
    @foreach ($m->aksi as $a => $n)<form method="post" action="/m/{{ $m->kunci }}/{{ $x->id }}/aksi/{{ $a }}" data-yakin="{{ $n }}?">@csrf<button type="submit" class="tombol tombol-2">{{ $n }}</button></form>@endforeach
    <a href="/m/{{ $m->kunci }}/{{ $x->id }}/ubah" class="tombol"><x-ikon nama="pensil" kelas="size-4" />Ubah</a>
  @endif
</x-slot:aksi>
<div class="kartu p-5 sm:p-6"><dl class="grid gap-x-8 gap-y-5 sm:grid-cols-2">
@foreach ($m->kolom as $k)<div class="{{ in_array($k->tipe, ['teksarea', 'baris', 'banyak', 'daftar']) ? 'sm:col-span-2' : '' }}"><dt class="text-sm text-tinta-2">{{ $k->label }}</dt><dd class="mt-0.5 font-medium break-words">@include('modul.nilai')</dd></div>@endforeach
</dl></div>
@if (! empty($x->tanda) && is_array($x->tanda) && $m->kunci === 'klaim')<div class="kartu mt-5 border-kunyit/40 bg-kunyit-muda p-5"><h2>Perlu diperiksa</h2><ul class="mt-2 list-disc pl-5 text-sm">@foreach ($x->tanda as $t)<li>{{ $t }}</li>@endforeach</ul></div>@endif
@if ($m->kunci === 'pinjaman' && $x->daftarAngsuran->isNotEmpty())<div class="kartu mt-5 overflow-x-auto" tabindex="0"><table class="tabel"><caption class="px-4 pt-4 text-left text-lg font-bold">Jadwal angsuran</caption><thead><tr><th>Ke</th><th>Jatuh tempo</th><th class="kanan">Jumlah</th><th>Status</th></tr></thead><tbody>@foreach ($x->daftarAngsuran->sortBy('ke') as $a)<tr><td>{{ $a->ke }}</td><td>{{ tgl($a->jatuh_tempo) }}</td><td class="kanan">{{ rp($a->jumlah) }}</td><td><x-status :nilai="$a->status" /></td></tr>@endforeach</tbody></table></div>@endif
@if ($langkah->isNotEmpty())<div class="mt-5">@include('persetujuan.langkah', ['langkah' => $langkah])</div>@endif
@if ($kelola && $m->bolehHapus)<form method="post" action="/m/{{ $m->kunci }}/{{ $x->id }}" class="mt-6" data-yakin="Hapus {{ $m->satuan }} ini? Tindakan ini tidak bisa dibatalkan.">@csrf @method('delete')<button type="submit" class="tombol-teks text-bata hover:text-bata"><x-ikon nama="hapus" kelas="size-4" />Hapus {{ $m->satuan }}</button></form>@endif
</x-tata>
