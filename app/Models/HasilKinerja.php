<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HasilKinerja extends Dasar
{
    protected $table = 'hasil_kinerja';

    protected function casts(): array
    {
        return [
            'nilai_kpi' => 'float',
            'nilai_kompetensi' => 'float',
            'nilai_perilaku' => 'float',
            'nilai_akhir' => 'float',
            'nilai_kalibrasi' => 'float',
            'potensi' => 'integer',
            'terbit' => 'boolean',
        ];
    }

    public function siklusKinerja(): BelongsTo
    {
        return $this->belongsTo(SiklusKinerja::class, 'siklus_kinerja_id');
    }

    public function karyawan(): BelongsTo
    {
        return $this->belongsTo(Karyawan::class, 'karyawan_id');
    }
}
