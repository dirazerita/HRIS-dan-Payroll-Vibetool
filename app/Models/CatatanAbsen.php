<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CatatanAbsen extends Dasar
{
    protected $table = 'catatan_absen';

    protected function casts(): array
    {
        return [
            'waktu' => 'datetime',
            'mesin_absen_id' => 'integer',
            'lintang' => 'float',
            'bujur' => 'float',
            'luring' => 'boolean',
            'mentah' => 'array',
        ];
    }

    public function karyawan(): BelongsTo
    {
        return $this->belongsTo(Karyawan::class, 'karyawan_id');
    }
}
