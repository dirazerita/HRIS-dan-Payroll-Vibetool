<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Kpi extends Dasar
{
    protected $table = 'kpi';

    protected function casts(): array
    {
        return [
            'target' => 'float',
            'realisasi' => 'float',
            'bobot' => 'float',
        ];
    }

    public function karyawan(): BelongsTo
    {
        return $this->belongsTo(Karyawan::class, 'karyawan_id');
    }

    public function siklusKinerja(): BelongsTo
    {
        return $this->belongsTo(SiklusKinerja::class, 'siklus_kinerja_id');
    }
}
