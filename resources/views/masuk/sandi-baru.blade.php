<x-pintu judul="Buat kata sandi baru">
<form method="post" action="/sandi-baru" class="space-y-4">@csrf<input type="hidden" name="token" value="{{ $token }}"><input type="hidden" name="email" value="{{ $email }}">
<div><label class="label" for="p1">Kata sandi baru</label><input class="isian" id="p1" name="password" type="password" autocomplete="new-password" required><p class="bantuan">Minimal 8 karakter, ada huruf dan angka.</p></div>
<div><label class="label" for="p2">Ulangi kata sandi</label><input class="isian" id="p2" name="password_confirmation" type="password" autocomplete="new-password" required></div><button type="submit" class="tombol w-full">Simpan</button></form>
</x-pintu>
