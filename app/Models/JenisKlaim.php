<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

class JenisKlaim extends Dasar
{
    protected $table = 'jenis_klaim';

    protected function casts(): array
    {
        return [
            'plafon_tahun' => 'integer',
            'plafon_sekali' => 'integer',
            'perlu_struk' => 'boolean',
            'masuk_gaji' => 'boolean',
            'aktif' => 'boolean',
        ];
    }

    public function klaim(): HasMany
    {
        return $this->hasMany(Klaim::class, 'jenis_klaim_id');
    }
}
