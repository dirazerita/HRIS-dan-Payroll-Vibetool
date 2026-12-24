<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Kunjungan extends Dasar
{
    protected $table = 'kunjungan';

    protected function casts(): array
    {
        return [
            'masuk' => 'datetime',
            'pulang' => 'datetime',
            'lintang' => 'float',
            'bujur' => 'float',
            'lintang_pulang' => 'float',
            'bujur_pulang' => 'float',
        ];
    }

    public function karyawan(): BelongsTo
    {
        return $this->belongsTo(Karyawan::class, 'karyawan_id');
    }
}
