<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Wawancara extends Dasar
{
    protected $table = 'wawancara';

    protected function casts(): array
    {
        return [
            'waktu' => 'datetime',
            'durasi_menit' => 'integer',
            'nilai' => 'array',
        ];
    }

    public function lamaran(): BelongsTo
    {
        return $this->belongsTo(Lamaran::class, 'lamaran_id');
    }

    public function pewawancara(): BelongsTo
    {
        return $this->belongsTo(Karyawan::class, 'pewawancara_id');
    }
}
