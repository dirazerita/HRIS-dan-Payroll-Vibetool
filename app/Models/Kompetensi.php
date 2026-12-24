<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

class Kompetensi extends Dasar
{
    protected $table = 'kompetensi';

    public function kompetensiJabatan(): HasMany
    {
        return $this->hasMany(KompetensiJabatan::class, 'kompetensi_id');
    }

    public function kompetensiKaryawan(): HasMany
    {
        return $this->hasMany(KompetensiKaryawan::class, 'kompetensi_id');
    }

    public function pengembangan(): HasMany
    {
        return $this->hasMany(Pengembangan::class, 'kompetensi_id');
    }

    public function pelatihan(): HasMany
    {
        return $this->hasMany(Pelatihan::class, 'kompetensi_id');
    }
}
