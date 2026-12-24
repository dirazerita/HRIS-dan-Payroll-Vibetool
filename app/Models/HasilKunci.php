<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HasilKunci extends Dasar
{
    protected $table = 'hasil_kunci';

    protected function casts(): array
    {
        return [
            'awal' => 'float',
            'target' => 'float',
            'sekarang' => 'float',
        ];
    }

    public function tujuan(): BelongsTo
    {
        return $this->belongsTo(Tujuan::class, 'tujuan_id');
    }
}
