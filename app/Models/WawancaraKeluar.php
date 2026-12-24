<?php

namespace App\Models;

use App\Dukungan\Tanggal;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WawancaraKeluar extends Dasar
{
    protected $table = 'wawancara_keluar';

    protected function casts(): array
    {
        return [
            'tanggal' => Tanggal::class,
            'kepuasan' => 'integer',
            'mau_kembali' => 'boolean',
        ];
    }

    public function karyawan(): BelongsTo
    {
        return $this->belongsTo(Karyawan::class, 'karyawan_id');
    }

    public function pewawancara(): BelongsTo
    {
        return $this->belongsTo(Karyawan::class, 'pewawancara_id');
    }
}
