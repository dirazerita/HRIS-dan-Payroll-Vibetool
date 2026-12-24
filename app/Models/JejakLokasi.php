<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class JejakLokasi extends Dasar
{
    protected $table = 'jejak_lokasi';

    protected function casts(): array
    {
        return [
            'waktu' => 'datetime',
            'lintang' => 'float',
            'bujur' => 'float',
            'akurasi' => 'float',
        ];
    }

    public function karyawan(): BelongsTo
    {
        return $this->belongsTo(Karyawan::class, 'karyawan_id');
    }
}
