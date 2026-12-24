<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

class LaporanPelanggaran extends Dasar
{
    protected $table = 'laporan_pelanggaran';

    protected function casts(): array
    {
        return [
            'isi' => 'encrypted',
        ];
    }

    public function pesanLaporan(): HasMany
    {
        return $this->hasMany(PesanLaporan::class, 'laporan_pelanggaran_id');
    }
}
