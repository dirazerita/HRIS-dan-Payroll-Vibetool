<x-pintu judul="Masuk">
<form method="post" action="/masuk" class="space-y-4">@csrf
  <div><label class="label" for="email">Email</label><input class="isian" id="email" name="email" type="email" value="{{ old('email') }}" autocomplete="username" required autofocus></div>
  <div><label class="label" for="password">Kata sandi</label><input class="isian" id="password" name="password" type="password" autocomplete="current-password" required></div>
  <div class="flex items-center justify-between"><label class="flex min-h-10 items-center gap-2 text-sm"><input type="checkbox" name="ingat" value="1" class="size-[18px] accent-daun">Tetap masuk</label><a href="/lupa-sandi" class="tombol-teks">Lupa kata sandi</a></div>
  <button type="submit" class="tombol w-full">Masuk</button>
</form>
@if (\App\Models\Pengaturan::nyala('google_aktif'))<a href="/masuk/google" class="tombol tombol-2 mt-3 w-full">Masuk dengan Google</a>@endif
@if (config('app.demo'))<div class="mt-6 border-t border-garis pt-4 text-sm"><p class="font-semibold">Akun contoh, kata sandi <code class="rounded bg-latar px-1.5 py-0.5">demo12345</code></p>
<div class="mt-2 grid gap-1.5" x-data>@foreach (['pemilik' => 'Pemilik, semua akses', 'hr' => 'HR dan payroll', 'keuangan' => 'Keuangan, menyetujui gaji', 'atasan' => 'Kepala tim', 'karyawan' => 'Karyawan'] as $a => $n)<button type="button" class="flex min-h-9 items-center justify-between rounded-lg border border-garis px-3 text-left hover:bg-latar" @click="document.getElementById('email').value = '{{ $a }}@contoh.test'; document.getElementById('password').value = 'demo12345'"><span>{{ $n }}</span><span class="text-tinta-2">{{ $a }}@contoh.test</span></button>@endforeach</div></div>@endif
<div class="mt-5 flex flex-wrap gap-x-5 gap-y-2 text-sm"><a class="tombol-teks" href="/karier">Lowongan kerja</a><a class="tombol-teks" href="/lapor">Lapor pelanggaran secara anonim</a></div>
</x-pintu>
