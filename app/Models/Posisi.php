<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Posisi extends Dasar
{
    protected $table = 'posisi';

    protected function casts(): array
    {
        return [
            'kuota' => 'integer',
        ];
    }

    public function jabatan(): BelongsTo
    {
        return $this->belongsTo(Jabatan::class, 'jabatan_id');
    }

    public function departemen(): BelongsTo
    {
        return $this->belongsTo(Departemen::class, 'departemen_id');
    }

    public function atasanPosisi(): BelongsTo
    {
        return $this->belongsTo(Posisi::class, 'atasan_posisi_id');
    }

    public function karyawan(): HasMany
    {
        return $this->hasMany(Karyawan::class, 'posisi_id');
    }
}
