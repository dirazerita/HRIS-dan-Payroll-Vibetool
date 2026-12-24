<?php

namespace App\Models;

use App\Dukungan\Tanggal;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Sertifikat extends Dasar
{
    protected $table = 'sertifikat';

    protected function casts(): array
    {
        return [
            'terbit' => Tanggal::class,
            'kedaluwarsa' => Tanggal::class,
        ];
    }

    public function karyawan(): BelongsTo
    {
        return $this->belongsTo(Karyawan::class, 'karyawan_id');
    }
}
