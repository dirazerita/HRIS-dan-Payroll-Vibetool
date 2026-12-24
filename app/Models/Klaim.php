<?php

namespace App\Models;

use App\Dukungan\Tanggal;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Klaim extends Dasar
{
    protected $table = 'klaim';

    protected function casts(): array
    {
        return [
            'perjalanan_id' => 'integer',
            'tanggal' => Tanggal::class,
            'jumlah' => 'integer',
            'disetujui' => 'integer',
            'tanda' => 'array',
        ];
    }

    public function karyawan(): BelongsTo
    {
        return $this->belongsTo(Karyawan::class, 'karyawan_id');
    }

    public function jenisKlaim(): BelongsTo
    {
        return $this->belongsTo(JenisKlaim::class, 'jenis_klaim_id');
    }

    public function periodeGaji(): BelongsTo
    {
        return $this->belongsTo(PeriodeGaji::class, 'periode_gaji_id');
    }
}
