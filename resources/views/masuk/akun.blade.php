@php $l = $u->pengelola() ? 'tata' : 'saya'; @endphp
<x-dynamic-component :component="$l" judul="Akun dan keamanan" kembali="/saya" lebar="max-w-3xl">
<div class="space-y-5">
<section class="kartu p-5 sm:p-6"><h2>{{ $u->nama }}</h2><p class="text-sm text-tinta-2">{{ $u->email }}, {{ $u->peran->nama }}</p></section>
<section class="kartu p-5 sm:p-6"><h2>Ganti kata sandi</h2><form method="post" action="/akun/sandi" class="mt-4 grid gap-4 sm:grid-cols-3">@csrf
<div><label class="label" for="s0">Kata sandi lama</label><input class="isian" id="s0" name="sandi_lama" type="password" autocomplete="current-password" required></div><div><label class="label" for="s1">Kata sandi baru</label><input class="isian" id="s1" name="password" type="password" autocomplete="new-password" required></div><div><label class="label" for="s2">Ulangi</label><input class="isian" id="s2" name="password_confirmation" type="password" autocomplete="new-password" required></div>
<div class="sm:col-span-3"><button type="submit" class="tombol">Ganti kata sandi</button><p class="bantuan">Minimal 8 karakter, ada huruf dan angka.</p></div></form></section>
<section class="kartu p-5 sm:p-6"><h2>Verifikasi dua langkah</h2>
@if (session('cadangan'))<div class="mt-3 rounded-lg bg-kunyit-muda p-4"><p class="font-semibold">Simpan kode cadangan ini. Masing-masing berlaku sekali, dan tidak ditampilkan lagi.</p><div class="mt-2 grid grid-cols-2 gap-1 font-mono sm:grid-cols-4">@foreach (session('cadangan') as $c)<span>{{ $c }}</span>@endforeach</div></div>@endif
@if ($u->totp_aktif)<p class="mt-2">Aktif. Setiap masuk memerlukan kode dari HP Anda.</p><form method="post" action="/akun/2fa/mati" class="mt-4 flex flex-wrap items-end gap-3">@csrf<div><label class="label" for="s3">Kata sandi</label><input class="isian" id="s3" name="sandi_lama" type="password" required></div><button type="submit" class="tombol tombol-2">Matikan</button></form>
@else<div class="mt-3 flex flex-wrap gap-6"><div class="rounded-lg border border-garis bg-white p-2">{!! $qr !!}</div><form method="post" action="/akun/2fa" class="max-w-sm flex-1 space-y-3">@csrf<p class="text-sm">Pindai dengan aplikasi autentikator, atau ketik kunci ini: <b class="break-all font-mono">{{ $rahasia }}</b></p><div><label class="label" for="k1">Kode 6 angka dari aplikasi</label><input class="isian" id="k1" name="kode" inputmode="numeric" autocomplete="one-time-code" required></div><button type="submit" class="tombol">Nyalakan</button></form></div>@endif</section>
</div>
</x-dynamic-component>
