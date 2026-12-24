<?php

namespace App\Models;

use App\Dukungan\Tanggal;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Absensi extends Dasar
{
    protected $table = 'absensi';

    protected function casts(): array
    {
        return [
            'tanggal' => Tanggal::class,
            'masuk' => 'datetime',
            'pulang' => 'datetime',
            'masuk_lintang' => 'float',
            'masuk_bujur' => 'float',
            'pulang_lintang' => 'float',
            'pulang_bujur' => 'float',
            'masuk_akurasi' => 'float',
            'pulang_akurasi' => 'float',
            'masuk_jarak' => 'integer',
            'pulang_jarak' => 'integer',
            'telat_menit' => 'integer',
            'pulang_cepat_menit' => 'integer',
            'kerja_menit' => 'integer',
            'istirahat_menit' => 'integer',
            'skor_wajah' => 'float',
            'tanda' => 'array',
        ];
    }

    public function karyawan(): BelongsTo
    {
        return $this->belongsTo(Karyawan::class, 'karyawan_id');
    }

    public function shift(): BelongsTo
    {
        return $this->belongsTo(Shift::class, 'shift_id');
    }

    public function lokasi(): BelongsTo
    {
        return $this->belongsTo(Lokasi::class, 'lokasi_id');
    }
}
