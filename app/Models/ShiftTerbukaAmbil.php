<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ShiftTerbukaAmbil extends Dasar
{
    protected $table = 'shift_terbuka_ambil';

    public function shiftTerbuka(): BelongsTo
    {
        return $this->belongsTo(ShiftTerbuka::class, 'shift_terbuka_id');
    }

    public function karyawan(): BelongsTo
    {
        return $this->belongsTo(Karyawan::class, 'karyawan_id');
    }
}
