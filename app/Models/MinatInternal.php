<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MinatInternal extends Dasar
{
    protected $table = 'minat_internal';

    public function karyawan(): BelongsTo
    {
        return $this->belongsTo(Karyawan::class, 'karyawan_id');
    }

    public function lowongan(): BelongsTo
    {
        return $this->belongsTo(Lowongan::class, 'lowongan_id');
    }
}
