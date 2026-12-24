<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Suksesi extends Dasar
{
    protected $table = 'suksesi';

    public function jabatan(): BelongsTo
    {
        return $this->belongsTo(Jabatan::class, 'jabatan_id');
    }

    public function pemegang(): BelongsTo
    {
        return $this->belongsTo(Karyawan::class, 'pemegang_id');
    }

    public function calon(): BelongsTo
    {
        return $this->belongsTo(Karyawan::class, 'calon_id');
    }
}
