<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

class KomponenGaji extends Dasar
{
    protected $table = 'komponen_gaji';

    protected function casts(): array
    {
        return [
            'nominal' => 'integer',
            'kena_pajak' => 'boolean',
            'dasar_bpjs' => 'boolean',
            'dasar_thr' => 'boolean',
            'prorata' => 'boolean',
            'untuk_semua' => 'boolean',
            'urutan' => 'integer',
            'aktif' => 'boolean',
        ];
    }

    public function komponenKaryawan(): HasMany
    {
        return $this->hasMany(KomponenKaryawan::class, 'komponen_gaji_id');
    }
}
