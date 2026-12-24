<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Obrolan11 extends Dasar
{
    protected $table = 'obrolan_11';

    protected function casts(): array
    {
        return [
            'waktu' => 'datetime',
        ];
    }

    public function atasan(): BelongsTo
    {
        return $this->belongsTo(Karyawan::class, 'atasan_id');
    }

    public function karyawan(): BelongsTo
    {
        return $this->belongsTo(Karyawan::class, 'karyawan_id');
    }
}
