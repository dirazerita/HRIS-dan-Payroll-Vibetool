<?php

namespace App\Models;

use App\Dukungan\Tanggal;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SerahAset extends Dasar
{
    protected $table = 'serah_aset';

    protected function casts(): array
    {
        return [
            'diserahkan' => Tanggal::class,
            'dikembalikan' => Tanggal::class,
        ];
    }

    public function aset(): BelongsTo
    {
        return $this->belongsTo(Aset::class, 'aset_id');
    }

    public function karyawan(): BelongsTo
    {
        return $this->belongsTo(Karyawan::class, 'karyawan_id');
    }
}
