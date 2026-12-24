<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PerubahanData extends Dasar
{
    protected $table = 'perubahan_data';

    protected function casts(): array
    {
        return [
            'perubahan' => 'encrypted:array',
        ];
    }

    public function karyawan(): BelongsTo
    {
        return $this->belongsTo(Karyawan::class, 'karyawan_id');
    }
}
