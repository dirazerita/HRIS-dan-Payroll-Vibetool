<?php

namespace App\Models;

use App\Dukungan\Tanggal;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GajiDiMuka extends Dasar
{
    protected $table = 'gaji_di_muka';

    protected function casts(): array
    {
        return [
            'tanggal' => Tanggal::class,
            'jumlah' => 'integer',
            'biaya' => 'integer',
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
