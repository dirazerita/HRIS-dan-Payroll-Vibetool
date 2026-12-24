<?php

namespace App\Models;

use App\Dukungan\Tanggal;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Keluarga extends Dasar
{
    protected $table = 'keluarga';

    protected function casts(): array
    {
        return [
            'tanggal_lahir' => Tanggal::class,
            'tanggungan' => 'boolean',
            'ikut_bpjs' => 'boolean',
        ];
    }

    public function karyawan(): BelongsTo
    {
        return $this->belongsTo(Karyawan::class, 'karyawan_id');
    }
}
