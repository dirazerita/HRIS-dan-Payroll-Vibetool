<?php

namespace App\Models;

use App\Dukungan\Tanggal;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HasilBorongan extends Dasar
{
    protected $table = 'hasil_borongan';

    protected function casts(): array
    {
        return [
            'tanggal' => Tanggal::class,
            'jumlah' => 'float',
            'tarif' => 'integer',
            'total' => 'integer',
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
