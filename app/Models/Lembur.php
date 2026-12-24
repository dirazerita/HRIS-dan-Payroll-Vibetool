<?php

namespace App\Models;

use App\Dukungan\Tanggal;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Lembur extends Dasar
{
    protected $table = 'lembur';

    protected function casts(): array
    {
        return [
            'tanggal' => Tanggal::class,
            'jam' => 'float',
            'persetujuan_karyawan' => 'boolean',
            'upah' => 'integer',
        ];
    }

    public function karyawan(): BelongsTo
    {
        return $this->belongsTo(Karyawan::class, 'karyawan_id');
    }
}
