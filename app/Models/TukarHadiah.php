<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TukarHadiah extends Dasar
{
    protected $table = 'tukar_hadiah';

    protected function casts(): array
    {
        return [
            'poin' => 'integer',
        ];
    }

    public function hadiah(): BelongsTo
    {
        return $this->belongsTo(Hadiah::class, 'hadiah_id');
    }

    public function karyawan(): BelongsTo
    {
        return $this->belongsTo(Karyawan::class, 'karyawan_id');
    }
}
