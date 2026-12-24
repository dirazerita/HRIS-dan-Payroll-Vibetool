<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

class JenisCuti extends Dasar
{
    protected $table = 'jenis_cuti';

    protected function casts(): array
    {
        return [
            'berbayar' => 'boolean',
            'potong_saldo' => 'boolean',
            'jatah' => 'float',
            'min_bulan_kerja' => 'integer',
            'maks_bawa' => 'float',
            'hangus_bulan' => 'integer',
            'perlu_lampiran' => 'boolean',
            'maks_hari' => 'integer',
            'hitung_kalender' => 'boolean',
            'bisa_diuangkan' => 'boolean',
            'persen_upah' => 'integer',
            'aktif' => 'boolean',
        ];
    }

    public function mutasiCuti(): HasMany
    {
        return $this->hasMany(MutasiCuti::class, 'jenis_cuti_id');
    }

    public function cuti(): HasMany
    {
        return $this->hasMany(Cuti::class, 'jenis_cuti_id');
    }
}
