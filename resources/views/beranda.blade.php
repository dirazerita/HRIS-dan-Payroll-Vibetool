<x-tata judul="Beranda" :sub="tgl(today(), 'dddd, D MMMM YYYY')">
@isset($hadir)
<section class="grid gap-3 sm:grid-cols-2 lg:grid-cols-[1.4fr_1fr_1fr_1fr]">
  <a href="/kehadiran" class="kartu bg-daun-tua p-5 text-white hover:bg-daun"><p class="text-sm text-white/80">Hadir hari ini</p><p class="mt-1 text-4xl font-bold angka">{{ $hadir }}<span class="text-xl font-semibold text-white/70"> dari {{ $terjadwal }}</span></p><p class="mt-1 text-sm text-white/80">{{ $jumlah }} karyawan aktif</p></a>
  <a href="/kehadiran?status=telat" class="kartu p-5 hover:border-garis-2"><p class="text-sm text-tinta-2">Terlambat</p><p class="mt-1 text-3xl font-bold angka">{{ $telat }}</p></a>
  <a href="/kehadiran?status=belum" class="kartu p-5 hover:border-garis-2"><p class="text-sm text-tinta-2">Belum absen</p><p class="mt-1 text-3xl font-bold angka">{{ $belum }}</p></a>
  <a href="/kalender" class="kartu p-5 hover:border-garis-2"><p class="text-sm text-tinta-2">Cuti atau izin</p><p class="mt-1 text-3xl font-bold angka">{{ $cuti->count() }}</p></a>
</section>
@endisset
<div class="mt-5 grid gap-5 lg:grid-cols-[minmax(0,1.6fr)_minmax(0,1fr)]">
<div class="space-y-5">
  <section class="kartu"><div class="flex items-center justify-between px-5 pt-5"><h2>Menunggu persetujuan Anda</h2><a href="/persetujuan" class="tombol-teks">Buka semua</a></div>
  @forelse ($tunggu as [$p, $o, $r])<div class="flex flex-wrap items-center gap-x-4 gap-y-2 border-b border-garis px-5 py-3.5 last:border-0"><div class="min-w-0 flex-1"><p class="font-semibold">{{ $o->karyawan?->nama ?? 'Permintaan' }}</p><p class="text-sm text-tinta-2">{{ \App\Layanan\AlurPengajuan::JENIS[$p->jenis][1] }}: {{ $r }}</p></div><form method="post" action="/persetujuan/{{ $p->id }}">@csrf<input type="hidden" name="keputusan" value="setuju"><button type="submit" class="tombol tombol-2">Setujui</button></form></div>
  @empty<x-kosong judul="Tidak ada yang menunggu" isi="Pengajuan baru akan muncul di sini." />@endforelse</section>
  @isset($minggu)@php $maks = max(1, $minggu->max(fn ($x) => $x[1])); @endphp
  <section class="kartu p-5"><h2>Kehadiran 14 hari terakhir</h2><div class="mt-5 grid h-36 grid-cols-14 items-end gap-1.5" role="img" aria-label="Jumlah hadir per hari: @foreach ($minggu as [$t, $n]){{ tgl($t, 'D MMM') }} {{ $n }}, @endforeach">
    @foreach ($minggu as [$t, $n])<div class="flex h-full flex-col justify-end text-center" title="{{ tgl($t) }}: {{ $n }} hadir"><span class="text-xs font-semibold angka">{{ $n ?: '' }}</span><div class="mt-1 rounded-t {{ $t->isToday() ? 'bg-daun' : 'bg-[#8fc1ae]' }}" style="height: {{ round($n / $maks * 80) }}%"></div></div>@endforeach</div>
    <div class="mt-1.5 grid grid-cols-14 gap-1.5 text-center text-[11px] text-tinta-2">@foreach ($minggu as [$t])<span>{{ $t->day }}</span>@endforeach</div></section>@endisset
  @isset($gaji)<section class="kartu"><div class="flex items-center justify-between px-5 pt-5"><h2>Penggajian</h2><a href="/gaji" class="tombol-teks">Buka</a></div>
    @if ($thr)<p class="mx-5 mt-3 rounded-lg bg-kunyit-muda px-4 py-3 text-sm">Idulfitri {{ tgl($thr['hari']) }}. THR paling lambat dibayar {{ tgl($thr['batas']) }}.</p>@endif
    @forelse ($gaji as $g)<a href="/gaji/{{ $g->id }}" class="flex items-center gap-3 border-b border-garis px-5 py-3.5 last:border-0 hover:bg-latar"><span class="min-w-0 flex-1"><b class="block">{{ $g->nama }}</b><span class="text-sm text-tinta-2">Dibayar {{ tgl($g->tanggal_bayar) }}</span></span><span class="font-semibold angka">{{ rp($g->bersih) }}</span><x-status :nilai="$g->status" /></a>@empty<x-kosong judul="Belum ada periode gaji" />@endforelse</section>@endisset
</div>
<div class="space-y-5">
  @isset($mendekat)<section class="kartu p-5"><h2>Perlu diperhatikan</h2><ul class="mt-3 space-y-3 text-sm">
    @foreach ($mendekat as $x)<li class="flex gap-3"><span class="mt-1.5 size-2 shrink-0 rounded-full {{ ($x['sisa'] ?? 99) <= 7 ? 'bg-bata' : 'bg-kunyit' }}"></span><a href="{{ $x['tautan'] ?? '#' }}" class="hover:underline">{{ $x['teks'] }}</a></li>@endforeach
    @if (! count($mendekat))<li class="text-tinta-2">Tidak ada kontrak, dokumen, atau masa percobaan yang akan habis.</li>@endif
  </ul></section>
  @if ($ultah->isNotEmpty())<section class="kartu p-5"><h2>Ulang tahun</h2><ul class="mt-3 space-y-2 text-sm">@foreach ($ultah->take(6) as $k)<li class="flex justify-between gap-3"><span>{{ $k->nama }}</span><span class="text-tinta-2">{{ tgl($k->tanggal_lahir, 'D MMMM') }}</span></li>@endforeach</ul></section>@endif @endisset
  @isset($cuti)<section class="kartu p-5"><h2>Tidak masuk hari ini</h2><ul class="mt-3 space-y-2 text-sm">@forelse ($cuti as $c)<li><b>{{ $c->karyawan->nama }}</b><span class="block text-tinta-2">{{ $c->jenisCuti->nama }} sampai {{ tgl($c->selesai) }}</span></li>@empty<li class="text-tinta-2">Tidak ada yang cuti.</li>@endforelse</ul></section>@endisset
  @if (isset($lamaran) || isset($tiket))<section class="kartu divide-y divide-garis">@isset($lamaran)<a href="/rekrutmen" class="flex justify-between p-4 text-sm hover:bg-latar"><span>Lamaran belum disaring</span><b class="angka">{{ $lamaran }}</b></a>@endisset @isset($tiket)<a href="/tiket" class="flex justify-between p-4 text-sm hover:bg-latar"><span>Tiket HR terbuka</span><b class="angka">{{ $tiket }}</b></a>@endisset</section>@endif
</div></div>
</x-tata>
