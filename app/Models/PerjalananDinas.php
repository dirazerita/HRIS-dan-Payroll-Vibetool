<?php

namespace App\Models;

use App\Dukungan\Tanggal;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PerjalananDinas extends Dasar
{
    protected $table = 'perjalanan_dinas';

    protected function casts(): array
    {
        return [
            'mulai' => Tanggal::class,
            'selesai' => Tanggal::class,
            'uang_harian' => 'integer',
            'anggaran' => 'integer',
            'uang_muka' => 'integer',
            'realisasi' => 'integer',
        ];
    }

    public function karyawan(): BelongsTo
    {
        return $this->belongsTo(Karyawan::class, 'karyawan_id');
    }
}
