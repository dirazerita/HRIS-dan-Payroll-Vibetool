<?php

namespace App\Models;

use App\Dukungan\Tanggal;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DokumenKaryawan extends Dasar
{
    protected $table = 'dokumen_karyawan';

    protected function casts(): array
    {
        return [
            'kedaluwarsa' => Tanggal::class,
            'rahasia' => 'boolean',
        ];
    }

    public function karyawan(): BelongsTo
    {
        return $this->belongsTo(Karyawan::class, 'karyawan_id');
    }
}
