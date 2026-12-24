<?php

namespace App\Models;

use App\Dukungan\Tanggal;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class KemajuanKursus extends Dasar
{
    protected $table = 'kemajuan_kursus';

    protected function casts(): array
    {
        return [
            'materi_selesai' => 'array',
            'nilai' => 'float',
            'percobaan' => 'integer',
            'lulus_pada' => 'datetime',
            'tenggat' => Tanggal::class,
        ];
    }

    public function kursus(): BelongsTo
    {
        return $this->belongsTo(Kursus::class, 'kursus_id');
    }

    public function karyawan(): BelongsTo
    {
        return $this->belongsTo(Karyawan::class, 'karyawan_id');
    }
}
