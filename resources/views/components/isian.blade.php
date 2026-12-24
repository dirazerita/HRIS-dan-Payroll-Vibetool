@props(['k', 'm' => null, 'nilai' => null, 'awalan' => ''])
@php
/** @var \App\Modul\Kolom $k */
$nama = $awalan ? "{$awalan}[{$k->nama}]" : $k->nama;
$kunci = $awalan ? "{$awalan}.{$k->nama}" : $k->nama;
$id = 'f_'.str_replace(['[', ']', '.'], '_', $nama);
$v = $nilai ?? ($m?->{$k->nama} ?? null);
if ($v instanceof \DateTimeInterface) { $v = $k->tipe === 'waktu' ? $v->format('Y-m-d\TH:i') : $v->format('Y-m-d'); }
if ($k->tipe === 'waktu' && ($k->opsi['bawaan'] ?? '') === 'hari_ini' && ! $m?->exists && ! old($kunci)) { $v = now()->format('Y-m-d\TH:i'); }
$lama = old($kunci, $v);
$wajib = $k->wajib();
$salah = $errors->first($kunci);
$atr = 'id="'.$id.'" name="'.$nama.'"'.($wajib && ! in_array($k->tipe, ['ya', 'berkas', 'gambar', 'banyak']) ? ' required' : '').($salah ? ' aria-invalid="true" aria-describedby="'.$id.'_galat"' : '');
$penuh = in_array($k->tipe, ['teksarea', 'daftar', 'baris', 'minggu', 'banyak'], true);
@endphp
<div {{ $attributes->class(['sm:col-span-2' => $penuh]) }}>
@if ($k->tipe === 'ya')
  <input type="hidden" name="{{ $nama }}" value="0">
  <label class="flex min-h-10 items-center gap-2.5 text-[15px] font-medium sm:mt-6"><input type="checkbox" id="{{ $id }}" name="{{ $nama }}" value="1" class="size-5 accent-daun" @checked($lama)>{{ $k->label }}</label>
@else
  <label class="label" for="{{ $id }}">{{ $k->label }}@unless ($wajib)<span class="font-normal text-tinta-3"> (opsional)</span>@endunless</label>
  @switch ($k->tipe)
    @case ('teksarea') @case ('daftar')
      <textarea {!! $atr !!} rows="{{ $k->opsi['tinggi'] ?? 3 }}" class="isian">{{ is_array($lama) ? implode("\n", $lama) : $lama }}</textarea> @break
    @case ('pilih')
      <select {!! $atr !!} class="isian"><option value="">Pilih</option>@foreach ($k->pilihan as $a => $b)<option value="{{ $a }}" @selected((string) $lama === (string) $a)>{{ $b }}</option>@endforeach</select> @break
    @case ('banyak')
      <div class="grid gap-x-5 sm:grid-cols-2 lg:grid-cols-3">@foreach ($k->pilihan as $a => $b)<label class="flex min-h-9 items-center gap-2 text-sm"><input type="checkbox" name="{{ $nama }}[]" value="{{ $a }}" class="size-[18px] accent-daun" @checked(in_array($a, (array) $lama))>{{ $b }}</label>@endforeach</div> @break
    @case ('relasi')
      <select {!! $atr !!} class="isian"><option value="">Pilih</option>@foreach (\App\Dukungan\Menu::pilihanRelasi($k, $lama) as $a => $b)<option value="{{ $a }}" @selected((string) $lama === (string) $a)>{{ $b }}</option>@endforeach</select> @break
    @case ('minggu')
      @php $s = \App\Models\Shift::where('aktif', true)->orderBy('masuk')->get(); $lama = (array) $lama; @endphp
      <div class="grid gap-3 sm:grid-cols-4 lg:grid-cols-7">@foreach (['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu', 'Minggu'] as $i => $h)<div><label class="mb-1 block text-xs font-semibold text-tinta-2" for="{{ $id.$i }}">{{ $h }}</label><select id="{{ $id.$i }}" name="{{ $nama }}[{{ $i + 1 }}]" class="isian text-sm"><option value="">Libur</option>@foreach ($s as $x)<option value="{{ $x->id }}" @selected((int) ($lama[$i + 1] ?? 0) === $x->id)>{{ $x->nama }}</option>@endforeach</select></div>@endforeach</div> @break
    @case ('baris')
      @php $isi = collect((array) $lama)->map(fn ($b) => collect($b)->map(fn ($x) => is_array($x) ? implode("\n", $x) : $x)->all())->values()->all(); $kosong = array_map(fn ($c) => $c->pilihan ? array_key_first($c->pilihan) : '', $k->isi); @endphp
      <div x-data="baris(@js($isi), @js($kosong))" class="space-y-3">
        <template x-for="(b, i) in isi" :key="i"><div class="grid gap-3 rounded-lg border border-garis bg-latar/60 p-3 sm:grid-cols-[repeat(var(--n),minmax(0,1fr))_auto]" style="--n: {{ min(count($k->isi), 4) }}">
          @foreach ($k->isi as $c)<div><label class="mb-1 block text-xs font-semibold text-tinta-2" :for="`{{ $id }}_${i}_{{ $c->nama }}`">{{ $c->label }}</label>
            @if ($c->tipe === 'pilih')<select :id="`{{ $id }}_${i}_{{ $c->nama }}`" :name="`{{ $nama }}[${i}][{{ $c->nama }}]`" x-model="b.{{ $c->nama }}" class="isian text-sm">@foreach ($c->pilihan as $a => $l)<option value="{{ $a }}">{{ $l }}</option>@endforeach</select>
            @elseif ($c->tipe === 'daftar')<textarea :id="`{{ $id }}_${i}_{{ $c->nama }}`" :name="`{{ $nama }}[${i}][{{ $c->nama }}]`" x-model="b.{{ $c->nama }}" rows="3" class="isian text-sm"></textarea>
            @elseif ($c->tipe === 'ya')<input type="checkbox" value="1" :id="`{{ $id }}_${i}_{{ $c->nama }}`" :name="`{{ $nama }}[${i}][{{ $c->nama }}]`" x-model="b.{{ $c->nama }}" class="mt-2 size-5 accent-daun">
            @else<input :id="`{{ $id }}_${i}_{{ $c->nama }}`" type="{{ $c->berupaAngka() ? 'number' : 'text' }}" step="any" :name="`{{ $nama }}[${i}][{{ $c->nama }}]`" x-model="b.{{ $c->nama }}" class="isian text-sm">@endif</div>@endforeach
          <div class="flex items-end gap-1"><button type="button" class="grid size-10 place-items-center rounded-lg text-tinta-2 hover:bg-garis" @click="naik(i)" aria-label="Naikkan"><x-ikon nama="bawah" kelas="size-4 rotate-180" /></button><button type="button" class="grid size-10 place-items-center rounded-lg text-bata hover:bg-bata-muda" @click="hapus(i)" aria-label="Hapus baris"><x-ikon nama="hapus" kelas="size-4" /></button></div>
        </div></template>
        <button type="button" class="tombol tombol-2" @click="tambah"><x-ikon nama="tambah" kelas="size-4" />Tambah baris</button>
      </div> @break
    @case ('berkas') @case ('gambar')
      <input type="file" {!! $atr !!} accept="{{ $k->tipe === 'gambar' ? 'image/*' : '.pdf,.jpg,.jpeg,.png,.webp,.doc,.docx,.xls,.xlsx,.csv,.txt' }}" class="isian file:mr-3 file:rounded-md file:border-0 file:bg-latar file:px-3 file:py-1.5 file:text-sm file:font-semibold" {{ $wajib && ! $v ? 'required' : '' }}>
      @if ($v)<p class="bantuan">Berkas sudah ada. Pilih berkas baru untuk menggantinya.</p>@endif @break
    @case ('uang')
      <div class="relative"><span class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-tinta-2">Rp</span><input type="number" min="0" step="1" inputmode="numeric" {!! $atr !!} value="{{ $lama }}" class="isian angka pl-10"></div> @break
    @default
      <input {!! $atr !!} type="{{ ['angka' => 'number', 'desimal' => 'number', 'koordinat' => 'number', 'tanggal' => 'date', 'waktu' => 'datetime-local', 'jam' => 'time', 'email' => 'email', 'tautan' => 'url', 'warna' => 'color'][$k->tipe] ?? 'text' }}" @if (in_array($k->tipe, ['desimal', 'koordinat'])) step="any" @endif value="{{ $k->rahasia() && $v ? old($kunci) : $lama }}" @if ($k->rahasia()) placeholder="{{ $v ? 'Sudah diisi. Tulis ulang untuk mengganti' : '' }}" autocomplete="off" @endif class="isian {{ $k->tipe === 'warna' ? 'h-10 p-1' : '' }}">
  @endswitch
@endif
@if ($b = $k->opsi['bantuan'] ?? null)<p class="bantuan">{{ $b }}</p>@endif
@if ($salah)<p class="galat" id="{{ $id }}_galat">{{ $salah }}</p>@endif
</div>
