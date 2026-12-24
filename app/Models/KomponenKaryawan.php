<?php

namespace App\Models;

use App\Dukungan\Tanggal;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class KomponenKaryawan extends Dasar
{
    protected $table = 'komponen_karyawan';

    protected function casts(): array
    {
        return [
            'nominal' => 'integer',
            'mulai' => Tanggal::class,
            'selesai' => Tanggal::class,
        ];
    }

    public function karyawan(): BelongsTo
    {
        return $this->belongsTo(Karyawan::class, 'karyawan_id');
    }

    public function komponenGaji(): BelongsTo
    {
        return $this->belongsTo(KomponenGaji::class, 'komponen_gaji_id');
    }
}
