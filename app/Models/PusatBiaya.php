<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PusatBiaya extends Dasar
{
    protected $table = 'pusat_biaya';

    protected function casts(): array
    {
        return [
            'anggaran_tahun' => 'integer',
        ];
    }

    public function perusahaan(): BelongsTo
    {
        return $this->belongsTo(Perusahaan::class, 'perusahaan_id');
    }

    public function departemen(): HasMany
    {
        return $this->hasMany(Departemen::class, 'pusat_biaya_id');
    }

    public function karyawan(): HasMany
    {
        return $this->hasMany(Karyawan::class, 'pusat_biaya_id');
    }
}
