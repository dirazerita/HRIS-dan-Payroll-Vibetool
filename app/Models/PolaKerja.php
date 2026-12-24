<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

class PolaKerja extends Dasar
{
    protected $table = 'pola_kerja';

    protected function casts(): array
    {
        return [
            'hari' => 'array',
            'fleksibel' => 'boolean',
        ];
    }

    public function karyawan(): HasMany
    {
        return $this->hasMany(Karyawan::class, 'pola_kerja_id');
    }
}
