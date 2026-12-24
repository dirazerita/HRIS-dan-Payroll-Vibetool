<?php

namespace App\Models;

use App\Dukungan\Tanggal;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Penawaran extends Dasar
{
    protected $table = 'penawaran';

    protected function casts(): array
    {
        return [
            'gaji_pokok' => 'integer',
            'tunjangan' => 'integer',
            'mulai_kerja' => Tanggal::class,
            'berlaku_sampai' => Tanggal::class,
            'dijawab_pada' => 'datetime',
        ];
    }

    public function lamaran(): BelongsTo
    {
        return $this->belongsTo(Lamaran::class, 'lamaran_id');
    }
}
