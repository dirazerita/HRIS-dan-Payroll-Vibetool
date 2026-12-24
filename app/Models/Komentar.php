<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Komentar extends Dasar
{
    protected $table = 'komentar';

    public function kiriman(): BelongsTo
    {
        return $this->belongsTo(Kiriman::class, 'kiriman_id');
    }

    public function karyawan(): BelongsTo
    {
        return $this->belongsTo(Karyawan::class, 'karyawan_id');
    }
}
