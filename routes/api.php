<?php

use App\Http\Controllers\ApiController as A;
use App\Http\Controllers\SayaController;
use Illuminate\Support\Facades\Route;

Route::prefix('hp')->group(function () {
    Route::post('masuk', [A::class, 'masuk'])->middleware('throttle:20,1');
    Route::middleware(['kunci:hp', 'throttle:240,1'])->group(function () {
        Route::post('keluar', [A::class, 'keluar']);
        Route::get('beranda', [A::class, 'beranda']);
        Route::post('absen', [A::class, 'absen']);
        Route::post('jejak', [SayaController::class, 'jejak']);
        Route::get('kehadiran', [A::class, 'kehadiran']);
        Route::get('pengajuan', [A::class, 'pengajuan']);
        Route::get('formulir/{jenis}', [A::class, 'formulir']);
        Route::post('pengajuan/{jenis}', [A::class, 'ajukan']);
        Route::post('pengajuan/{jenis}/{id}/batal', [A::class, 'batalkan'])->whereNumber('id');
        Route::get('persetujuan', [A::class, 'persetujuan']);
        Route::post('persetujuan/{id}', [A::class, 'putuskan'])->whereNumber('id');
        Route::get('slip', [A::class, 'slip']);
        Route::get('slip/{id}', [A::class, 'lihatSlip'])->whereNumber('id');
        Route::get('slip/{id}/pdf', [A::class, 'pdfSlip'])->whereNumber('id');
        Route::get('notifikasi', [A::class, 'notifikasi']);
    });
});

Route::prefix('v1')->middleware('throttle:120,1')->group(function () {
    Route::get('karyawan', [A::class, 'xKaryawan'])->middleware('kunci:integrasi,karyawan:baca');
    Route::get('kehadiran', [A::class, 'xKehadiran'])->middleware('kunci:integrasi,kehadiran:baca');
    Route::post('kehadiran', [A::class, 'xTulisKehadiran'])->middleware('kunci:integrasi,kehadiran:tulis');
    Route::get('cuti', [A::class, 'xCuti'])->middleware('kunci:integrasi,cuti:baca');
    Route::get('gaji', [A::class, 'xGaji'])->middleware('kunci:integrasi,gaji:baca');
    Route::get('lamaran', [A::class, 'xLamaran'])->middleware('kunci:integrasi,rekrutmen:baca');
});
