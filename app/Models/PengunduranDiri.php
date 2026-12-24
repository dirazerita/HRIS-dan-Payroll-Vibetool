<?php

namespace App\Models;

use App\Dukungan\Tanggal;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PengunduranDiri extends Dasar
{
    protected $table = 'pengunduran_diri';

    protected function casts(): array
    {
        return [
            'tanggal_terakhir' => Tanggal::class,
        ];
    }

    public function karyawan(): BelongsTo
    {
        return $this->belongsTo(Karyawan::class, 'karyawan_id');
    }
}
