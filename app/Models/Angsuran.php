<?php

namespace App\Models;

use App\Dukungan\Tanggal;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Angsuran extends Dasar
{
    protected $table = 'angsuran';

    protected function casts(): array
    {
        return [
            'ke' => 'integer',
            'jatuh_tempo' => Tanggal::class,
            'jumlah' => 'integer',
        ];
    }

    public function pinjaman(): BelongsTo
    {
        return $this->belongsTo(Pinjaman::class, 'pinjaman_id');
    }

    public function periodeGaji(): BelongsTo
    {
        return $this->belongsTo(PeriodeGaji::class, 'periode_gaji_id');
    }
}
