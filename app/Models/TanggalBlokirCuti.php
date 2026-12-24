<?php

namespace App\Models;

use App\Dukungan\Tanggal;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TanggalBlokirCuti extends Dasar
{
    protected $table = 'tanggal_blokir_cuti';

    protected function casts(): array
    {
        return [
            'mulai' => Tanggal::class,
            'selesai' => Tanggal::class,
        ];
    }

    public function departemen(): BelongsTo
    {
        return $this->belongsTo(Departemen::class, 'departemen_id');
    }
}
