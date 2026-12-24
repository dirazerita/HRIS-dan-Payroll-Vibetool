<x-pintu judul="Lupa kata sandi">
@if ($email)<form method="post" action="/lupa-sandi" class="space-y-4">@csrf<div><label class="label" for="email">Email akun Anda</label><input class="isian" id="email" name="email" type="email" required autofocus></div><button type="submit" class="tombol w-full">Kirim tautan</button></form>
@else<p>Minta HR perusahaan Anda mengatur ulang kata sandi. Anda akan mendapat kata sandi sementara.</p>@endif
<a href="/masuk" class="tombol-teks mt-5">Kembali ke halaman masuk</a>
</x-pintu>
