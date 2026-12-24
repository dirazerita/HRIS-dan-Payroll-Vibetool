<?php

namespace App\Models;

use App\Dukungan\Tanggal;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Jadwal extends Dasar
{
    protected $table = 'jadwal';

    protected function casts(): array
    {
        return [
            'tanggal' => Tanggal::class,
            'libur' => 'boolean',
            'terbit' => 'boolean',
        ];
    }

    public function karyawan(): BelongsTo
    {
        return $this->belongsTo(Karyawan::class, 'karyawan_id');
    }

    public function shift(): BelongsTo
    {
        return $this->belongsTo(Shift::class, 'shift_id');
    }
}
