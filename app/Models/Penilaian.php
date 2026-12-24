<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Penilaian extends Dasar
{
    protected $table = 'penilaian';

    protected function casts(): array
    {
        return [
            'jawaban' => 'array',
            'nilai' => 'float',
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

    public function penilai(): BelongsTo
    {
        return $this->belongsTo(Karyawan::class, 'penilai_id');
    }
}
