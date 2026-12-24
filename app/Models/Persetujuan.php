<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Persetujuan extends Dasar
{
    protected $table = 'persetujuan';

    protected function casts(): array
    {
        return [
            'objek_id' => 'integer',
            'langkah' => 'integer',
            'diputus_pada' => 'datetime',
            'eskalasi_pada' => 'datetime',
        ];
    }

    public function penyetuju(): BelongsTo
    {
        return $this->belongsTo(Karyawan::class, 'penyetuju_id');
    }

    public function peran(): BelongsTo
    {
        return $this->belongsTo(Peran::class, 'peran_id');
    }

    public function diputusOleh(): BelongsTo
    {
        return $this->belongsTo(User::class, 'diputus_oleh');
    }
}
