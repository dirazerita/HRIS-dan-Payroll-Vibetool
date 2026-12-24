<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Angka pajak dari sistem lama bila aplikasi mulai dipakai di tengah tahun. */
class SaldoPajakAwal extends Dasar
{
    protected $table = 'saldo_pajak_awal';

    public function karyawan(): BelongsTo
    {
        return $this->belongsTo(Karyawan::class, 'karyawan_id');
    }
}
