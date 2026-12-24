<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Perusahaan extends Dasar
{
    protected $table = 'perusahaan';

    protected function casts(): array
    {
        return [
            'upah_minimum' => 'integer',
            'pola_hari' => 'integer',
            'rekening_nomor' => 'encrypted',
            'aktif' => 'boolean',
        ];
    }

    public function induk(): BelongsTo
    {
        return $this->belongsTo(Perusahaan::class, 'induk_id');
    }

    public function lokasi(): HasMany
    {
        return $this->hasMany(Lokasi::class, 'perusahaan_id');
    }

    public function pusatBiaya(): HasMany
    {
        return $this->hasMany(PusatBiaya::class, 'perusahaan_id');
    }

    public function departemen(): HasMany
    {
        return $this->hasMany(Departemen::class, 'perusahaan_id');
    }

    public function kelompokGaji(): HasMany
    {
        return $this->hasMany(KelompokGaji::class, 'perusahaan_id');
    }

    public function karyawan(): HasMany
    {
        return $this->hasMany(Karyawan::class, 'perusahaan_id');
    }

    public function aset(): HasMany
    {
        return $this->hasMany(Aset::class, 'perusahaan_id');
    }

    public function hariLibur(): HasMany
    {
        return $this->hasMany(HariLibur::class, 'perusahaan_id');
    }

    public function mesinAbsen(): HasMany
    {
        return $this->hasMany(MesinAbsen::class, 'perusahaan_id');
    }

    public function proyek(): HasMany
    {
        return $this->hasMany(Proyek::class, 'perusahaan_id');
    }

    public function periodeGaji(): HasMany
    {
        return $this->hasMany(PeriodeGaji::class, 'perusahaan_id');
    }

    public function buktiPotong(): HasMany
    {
        return $this->hasMany(BuktiPotong::class, 'perusahaan_id');
    }

    public function lowongan(): HasMany
    {
        return $this->hasMany(Lowongan::class, 'perusahaan_id');
    }

    public function pengumuman(): HasMany
    {
        return $this->hasMany(Pengumuman::class, 'perusahaan_id');
    }

    public function kasKecil(): HasMany
    {
        return $this->hasMany(KasKecil::class, 'perusahaan_id');
    }
}
