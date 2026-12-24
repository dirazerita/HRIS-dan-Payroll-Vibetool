<?php

namespace App\Models;

use App\Dukungan\Tanggal;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Cuti extends Dasar
{
    protected $table = 'cuti';

    protected function casts(): array
    {
        return [
            'mulai' => Tanggal::class,
            'selesai' => Tanggal::class,
            'setengah_hari' => 'boolean',
            'hari' => 'float',
        ];
    }

    public function karyawan(): BelongsTo
    {
        return $this->belongsTo(Karyawan::class, 'karyawan_id');
    }

    public function jenisCuti(): BelongsTo
    {
        return $this->belongsTo(JenisCuti::class, 'jenis_cuti_id');
    }

    public function pengganti(): BelongsTo
    {
        return $this->belongsTo(Karyawan::class, 'pengganti_id');
    }
}
