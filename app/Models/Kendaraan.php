<?php

namespace App\Models;

use App\Dukungan\Tanggal;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Kendaraan extends Dasar
{
    protected $table = 'kendaraan';

    protected function casts(): array
    {
        return [
            'pajak_sampai' => Tanggal::class,
            'servis_berikut' => Tanggal::class,
            'kilometer' => 'integer',
        ];
    }

    public function pengguna(): BelongsTo
    {
        return $this->belongsTo(Karyawan::class, 'pengguna_id');
    }
}
