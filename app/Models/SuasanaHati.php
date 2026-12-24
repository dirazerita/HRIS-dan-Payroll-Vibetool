<?php

namespace App\Models;

use App\Dukungan\Tanggal;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SuasanaHati extends Dasar
{
    protected $table = 'suasana_hati';

    protected function casts(): array
    {
        return [
            'tanggal' => Tanggal::class,
            'nilai' => 'integer',
        ];
    }

    public function karyawan(): BelongsTo
    {
        return $this->belongsTo(Karyawan::class, 'karyawan_id');
    }
}
