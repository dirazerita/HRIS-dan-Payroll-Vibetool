<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HasilTes extends Dasar
{
    protected $table = 'hasil_tes';

    protected function casts(): array
    {
        return [
            'mulai' => 'datetime',
            'selesai' => 'datetime',
            'jawaban' => 'array',
            'nilai' => 'float',
            'lulus' => 'boolean',
        ];
    }

    public function tes(): BelongsTo
    {
        return $this->belongsTo(Tes::class, 'tes_id');
    }

    public function lamaran(): BelongsTo
    {
        return $this->belongsTo(Lamaran::class, 'lamaran_id');
    }
}
