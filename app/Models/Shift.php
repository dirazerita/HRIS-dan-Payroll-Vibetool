<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

class Shift extends Dasar
{
    protected $table = 'shift';

    protected function casts(): array
    {
        return [
            'istirahat_menit' => 'integer',
            'toleransi_menit' => 'integer',
            'lintas_hari' => 'boolean',
            'tunjangan' => 'integer',
            'aktif' => 'boolean',
        ];
    }

    public function jadwal(): HasMany
    {
        return $this->hasMany(Jadwal::class, 'shift_id');
    }

    public function absensi(): HasMany
    {
        return $this->hasMany(Absensi::class, 'shift_id');
    }

    public function shiftTerbuka(): HasMany
    {
        return $this->hasMany(ShiftTerbuka::class, 'shift_id');
    }
}
