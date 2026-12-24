<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Materi extends Dasar
{
    protected $table = 'materi';

    protected function casts(): array
    {
        return [
            'urutan' => 'integer',
        ];
    }

    public function kursus(): BelongsTo
    {
        return $this->belongsTo(Kursus::class, 'kursus_id');
    }
}
