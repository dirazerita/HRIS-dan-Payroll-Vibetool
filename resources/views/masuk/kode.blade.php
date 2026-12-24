<x-pintu judul="Kode verifikasi" sub="Buka aplikasi autentikator di HP Anda, atau pakai satu kode cadangan.">
<form method="post" action="/masuk/kode" class="space-y-4">@csrf<div><label class="label" for="kode">Kode 6 angka</label><input class="isian text-center text-xl tracking-[.3em]" id="kode" name="kode" inputmode="numeric" autocomplete="one-time-code" maxlength="20" required autofocus></div><button type="submit" class="tombol w-full">Lanjut</button></form>
</x-pintu>
