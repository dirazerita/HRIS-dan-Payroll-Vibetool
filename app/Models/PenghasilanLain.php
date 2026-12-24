<?php

namespace App\Models;

use App\Dukungan\Tanggal;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PenghasilanLain extends Dasar
{
    protected $table = 'penghasilan_lain';

    protected function casts(): array
    {
        return [
            'nominal' => 'integer',
            'kena_pajak' => 'boolean',
            'tanggal' => Tanggal::class,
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
