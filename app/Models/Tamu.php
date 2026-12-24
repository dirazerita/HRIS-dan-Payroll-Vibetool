<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Tamu extends Dasar
{
    protected $table = 'tamu';

    protected function casts(): array
    {
        return [
            'datang' => 'datetime',
            'pulang' => 'datetime',
        ];
    }

    public function bertemu(): BelongsTo
    {
        return $this->belongsTo(Karyawan::class, 'bertemu_id');
    }
}
