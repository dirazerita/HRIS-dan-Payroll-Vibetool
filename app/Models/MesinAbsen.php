<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MesinAbsen extends Dasar
{
    protected $table = 'mesin_absen';

    protected function casts(): array
    {
        return [
            'terakhir_kontak' => 'datetime',
            'aktif' => 'boolean',
        ];
    }

    public function perusahaan(): BelongsTo
    {
        return $this->belongsTo(Perusahaan::class, 'perusahaan_id');
    }

    public function lokasi(): BelongsTo
    {
        return $this->belongsTo(Lokasi::class, 'lokasi_id');
    }
}
