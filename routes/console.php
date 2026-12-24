<?php

use App\Http\Controllers\LaporanController;
use App\Layanan\AlurPengajuan;
use App\Layanan\Kehadiran;
use App\Layanan\Pemberitahuan;
use App\Layanan\TugasHarian;
use App\Models\Peran;
use App\Models\Perusahaan;
use App\Models\User;
use Database\Seeders\DasarSeeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Str;

Artisan::command('hris:pasang {--perusahaan=} {--nama=} {--email=}', function () {
    $this->call('migrate', ['--force' => true]);
    (new DasarSeeder)->run();
    $peran = Peran::where('nama', 'Pemilik')->firstOrFail();
    if (User::where('peran_id', $peran->id)->exists()) {
        $this->info('Aplikasi sudah terpasang. Tabel dan data dasar sudah diperbarui.');

        return 0;
    }
    $c = trim((string) ($this->option('perusahaan') ?: $this->ask('Nama perusahaan')));
    $n = trim((string) ($this->option('nama') ?: $this->ask('Nama pemilik akun')));
    $e = strtolower(trim((string) ($this->option('email') ?: $this->ask('Email untuk masuk'))));
    if ($c === '' || $n === '' || ! filter_var($e, FILTER_VALIDATE_EMAIL)) {
        $this->error('Nama perusahaan, nama, dan email yang benar harus diisi.');

        return 1;
    }
    Perusahaan::firstOrCreate(['nama' => $c]);
    $sandi = Str::password(14, true, true, false);
    $u = new User(['nama' => $n, 'email' => $e, 'peran_id' => $peran->id, 'aktif' => true, 'wajib_ganti_sandi' => true]);
    $u->password = $sandi;
    $u->save();
    $this->info('Selesai. Masuk di '.url('/masuk'));
    $this->line("Email: {$e}");
    $this->line("Kata sandi sementara: {$sandi}");
    $this->line('Kata sandi ini hanya tampil sekali dan harus diganti saat pertama masuk.');

    return 0;
})->purpose('Pasang untuk dipakai sungguhan: tabel, data dasar, perusahaan, dan akun pemilik');

Artisan::command('hris:harian', function () {
    foreach (TugasHarian::jalankan() as $k => $v) {
        $this->line("{$k}: ".(is_scalar($v) ? $v : json_encode($v)));
    }
    $this->line('laporan terjadwal: '.LaporanController::kirimTerjadwal());
})->purpose('Pekerjaan harian: karier, kontrak, pengingat, jatah cuti, pembersihan data');

Artisan::command('hris:sering', function () {
    Kehadiran::pulangOtomatis();
    AlurPengajuan::eskalasi();
    Pemberitahuan::kirimAntrean();
})->purpose('Pekerjaan tiap lima menit: pesan keluar, eskalasi, jam pulang otomatis');

Schedule::command('hris:harian')->dailyAt('00:30')->withoutOverlapping();
Schedule::command('hris:sering')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('queue:work --stop-when-empty --max-time=50 --tries=3')->everyMinute()->withoutOverlapping();
