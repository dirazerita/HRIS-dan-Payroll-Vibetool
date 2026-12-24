<?php

namespace App\Models;

use App\Dukungan\Tanggal;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class KasKecil extends Dasar
{
    protected $table = 'kas_kecil';

    protected function casts(): array
    {
        return [
            'tanggal' => Tanggal::class,
            'jumlah' => 'integer',
        ];
    }

    public function perusahaan(): BelongsTo
    {
        return $this->belongsTo(Perusahaan::class, 'perusahaan_id');
    }

    public function karyawan(): BelongsTo
    {
        return $this->belongsTo(Karyawan::class, 'karyawan_id');
    }
}
