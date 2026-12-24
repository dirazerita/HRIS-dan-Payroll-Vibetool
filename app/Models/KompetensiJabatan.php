<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class KompetensiJabatan extends Dasar
{
    protected $table = 'kompetensi_jabatan';

    protected function casts(): array
    {
        return [
            'tingkat' => 'integer',
        ];
    }

    public function jabatan(): BelongsTo
    {
        return $this->belongsTo(Jabatan::class, 'jabatan_id');
    }

    public function kompetensi(): BelongsTo
    {
        return $this->belongsTo(Kompetensi::class, 'kompetensi_id');
    }
}
