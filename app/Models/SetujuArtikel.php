<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SetujuArtikel extends Dasar
{
    protected $table = 'setuju_artikel';

    protected function casts(): array
    {
        return [
            'disetujui_pada' => 'datetime',
        ];
    }

    public function artikel(): BelongsTo
    {
        return $this->belongsTo(Artikel::class, 'artikel_id');
    }

    public function karyawan(): BelongsTo
    {
        return $this->belongsTo(Karyawan::class, 'karyawan_id');
    }
}
