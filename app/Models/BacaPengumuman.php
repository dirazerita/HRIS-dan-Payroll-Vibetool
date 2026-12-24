<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BacaPengumuman extends Dasar
{
    protected $table = 'baca_pengumuman';

    protected function casts(): array
    {
        return [
            'dibaca_pada' => 'datetime',
        ];
    }

    public function pengumuman(): BelongsTo
    {
        return $this->belongsTo(Pengumuman::class, 'pengumuman_id');
    }

    public function karyawan(): BelongsTo
    {
        return $this->belongsTo(Karyawan::class, 'karyawan_id');
    }
}
