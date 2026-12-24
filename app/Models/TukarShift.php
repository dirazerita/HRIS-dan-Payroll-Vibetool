<?php

namespace App\Models;

use App\Dukungan\Tanggal;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TukarShift extends Dasar
{
    protected $table = 'tukar_shift';

    protected function casts(): array
    {
        return [
            'tanggal' => Tanggal::class,
            'tanggal_ganti' => Tanggal::class,
            'setuju_rekan' => 'boolean',
        ];
    }

    public function karyawan(): BelongsTo
    {
        return $this->belongsTo(Karyawan::class, 'karyawan_id');
    }

    public function dengan(): BelongsTo
    {
        return $this->belongsTo(Karyawan::class, 'dengan_id');
    }
}
