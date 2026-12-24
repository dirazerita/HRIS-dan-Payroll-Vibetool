<?php

use App\Http\Controllers\LaporanController;
use App\Layanan\AlurPengajuan;
use App\Layanan\Kehadiran;
use App\Layanan\Pemberitahuan;
use App\Layanan\TugasHarian;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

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
