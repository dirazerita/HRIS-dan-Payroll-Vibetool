<?php

namespace App\Models;

use App\Dukungan\Tanggal;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MutasiCuti extends Dasar
{
    protected $table = 'mutasi_cuti';

    protected function casts(): array
    {
        return [
            'tahun' => 'integer',
            'jumlah' => 'float',
            'tanggal' => Tanggal::class,
            'kedaluwarsa' => Tanggal::class,
            'cuti_id' => 'integer',
        ];
    }

    public function karyawan(): BelongsTo
    {
        return $this->belongsTo(Karyawan::class, 'karyawan_id');
    }

    public function jenisCuti(): BelongsTo
    {
        return $this->belongsTo(JenisCuti::class, 'jenis_cuti_id');
    }
}
