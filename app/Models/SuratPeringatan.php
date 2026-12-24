<?php

namespace App\Models;

use App\Dukungan\Tanggal;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SuratPeringatan extends Dasar
{
    protected $table = 'surat_peringatan';

    protected function casts(): array
    {
        return [
            'tanggal' => Tanggal::class,
            'berlaku_sampai' => Tanggal::class,
        ];
    }

    public function karyawan(): BelongsTo
    {
        return $this->belongsTo(Karyawan::class, 'karyawan_id');
    }
}
