<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PesanLaporan extends Dasar
{
    protected $table = 'pesan_laporan';

    protected function casts(): array
    {
        return [
            'dari_pelapor' => 'boolean',
            'isi' => 'encrypted',
        ];
    }

    public function laporanPelanggaran(): BelongsTo
    {
        return $this->belongsTo(LaporanPelanggaran::class, 'laporan_pelanggaran_id');
    }
}
