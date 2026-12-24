<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class KelompokGaji extends Dasar
{
    protected $table = 'kelompok_gaji';

    protected function casts(): array
    {
        return [
            'tanggal_mulai' => 'integer',
            'tanggal_gajian' => 'integer',
        ];
    }

    public function perusahaan(): BelongsTo
    {
        return $this->belongsTo(Perusahaan::class, 'perusahaan_id');
    }

    public function karyawan(): HasMany
    {
        return $this->hasMany(Karyawan::class, 'kelompok_gaji_id');
    }

    public function periodeGaji(): HasMany
    {
        return $this->hasMany(PeriodeGaji::class, 'kelompok_gaji_id');
    }
}
