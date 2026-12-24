<?php

namespace App\Models;

use App\Dukungan\Tanggal;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Surat extends Dasar
{
    protected $table = 'surat';

    protected function casts(): array
    {
        return [
            'tanggal' => Tanggal::class,
            'ttd_perusahaan_pada' => 'datetime',
            'ttd_karyawan_pada' => 'datetime',
        ];
    }

    public function templatSurat(): BelongsTo
    {
        return $this->belongsTo(TemplatSurat::class, 'templat_surat_id');
    }

    public function karyawan(): BelongsTo
    {
        return $this->belongsTo(Karyawan::class, 'karyawan_id');
    }

    public function ttdPerusahaanOleh(): BelongsTo
    {
        return $this->belongsTo(User::class, 'ttd_perusahaan_oleh');
    }
}
