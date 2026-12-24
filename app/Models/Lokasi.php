<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Lokasi extends Dasar
{
    protected $table = 'lokasi';

    protected function casts(): array
    {
        return [
            'lintang' => 'float',
            'bujur' => 'float',
            'radius' => 'integer',
            'upah_minimum' => 'integer',
            'aktif' => 'boolean',
        ];
    }

    public function perusahaan(): BelongsTo
    {
        return $this->belongsTo(Perusahaan::class, 'perusahaan_id');
    }

    public function karyawan(): HasMany
    {
        return $this->hasMany(Karyawan::class, 'lokasi_id');
    }

    public function riwayatKarier(): HasMany
    {
        return $this->hasMany(RiwayatKarier::class, 'lokasi_id');
    }

    public function absensi(): HasMany
    {
        return $this->hasMany(Absensi::class, 'lokasi_id');
    }

    public function mesinAbsen(): HasMany
    {
        return $this->hasMany(MesinAbsen::class, 'lokasi_id');
    }

    public function shiftTerbuka(): HasMany
    {
        return $this->hasMany(ShiftTerbuka::class, 'lokasi_id');
    }

    public function ruang(): HasMany
    {
        return $this->hasMany(Ruang::class, 'lokasi_id');
    }
}
