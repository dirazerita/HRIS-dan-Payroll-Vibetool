<?php

namespace App\Models;

use App\Dukungan\Tanggal;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Natura extends Dasar
{
    protected $table = 'natura';

    protected function casts(): array
    {
        return [
            'tanggal' => Tanggal::class,
            'nilai' => 'integer',
            'batas_bebas' => 'integer',
            'kena_pajak' => 'integer',
        ];
    }

    public function karyawan(): BelongsTo
    {
        return $this->belongsTo(Karyawan::class, 'karyawan_id');
    }

    public function periodeGaji(): BelongsTo
    {
        return $this->belongsTo(PeriodeGaji::class, 'periode_gaji_id');
    }
}
