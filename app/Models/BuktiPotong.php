<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BuktiPotong extends Dasar
{
    protected $table = 'bukti_potong';

    protected function casts(): array
    {
        return [
            'tahun' => 'integer',
            'bulan_awal' => 'integer',
            'bulan_akhir' => 'integer',
            'rincian' => 'array',
            'terbit' => 'boolean',
        ];
    }

    public function karyawan(): BelongsTo
    {
        return $this->belongsTo(Karyawan::class, 'karyawan_id');
    }

    public function perusahaan(): BelongsTo
    {
        return $this->belongsTo(Perusahaan::class, 'perusahaan_id');
    }
}
