<?php

namespace App\Models;

use App\Dukungan\Tanggal;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class KoreksiAbsen extends Dasar
{
    protected $table = 'koreksi_absen';

    protected function casts(): array
    {
        return [
            'tanggal' => Tanggal::class,
        ];
    }

    public function karyawan(): BelongsTo
    {
        return $this->belongsTo(Karyawan::class, 'karyawan_id');
    }
}
