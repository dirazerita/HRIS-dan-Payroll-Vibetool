<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Jabatan extends Dasar
{
    protected $table = 'jabatan';

    public function grade(): BelongsTo
    {
        return $this->belongsTo(Grade::class, 'grade_id');
    }

    public function posisi(): HasMany
    {
        return $this->hasMany(Posisi::class, 'jabatan_id');
    }

    public function karyawan(): HasMany
    {
        return $this->hasMany(Karyawan::class, 'jabatan_id');
    }

    public function riwayatKarier(): HasMany
    {
        return $this->hasMany(RiwayatKarier::class, 'jabatan_id');
    }

    public function permintaanTk(): HasMany
    {
        return $this->hasMany(PermintaanTk::class, 'jabatan_id');
    }

    public function lowongan(): HasMany
    {
        return $this->hasMany(Lowongan::class, 'jabatan_id');
    }

    public function kompetensiJabatan(): HasMany
    {
        return $this->hasMany(KompetensiJabatan::class, 'jabatan_id');
    }

    public function suksesi(): HasMany
    {
        return $this->hasMany(Suksesi::class, 'jabatan_id');
    }
}
