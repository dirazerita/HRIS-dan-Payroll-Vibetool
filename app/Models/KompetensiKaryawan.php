<?php

namespace App\Models;

use App\Dukungan\Tanggal;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class KompetensiKaryawan extends Dasar
{
    protected $table = 'kompetensi_karyawan';

    protected function casts(): array
    {
        return [
            'tingkat' => 'integer',
            'dinilai_pada' => Tanggal::class,
        ];
    }

    public function karyawan(): BelongsTo
    {
        return $this->belongsTo(Karyawan::class, 'karyawan_id');
    }

    public function kompetensi(): BelongsTo
    {
        return $this->belongsTo(Kompetensi::class, 'kompetensi_id');
    }
}
