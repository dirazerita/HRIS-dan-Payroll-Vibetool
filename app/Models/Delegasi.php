<?php

namespace App\Models;

use App\Dukungan\Tanggal;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Delegasi extends Dasar
{
    protected $table = 'delegasi';

    protected function casts(): array
    {
        return [
            'mulai' => Tanggal::class,
            'selesai' => Tanggal::class,
        ];
    }

    public function dari(): BelongsTo
    {
        return $this->belongsTo(Karyawan::class, 'dari_id');
    }

    public function ke(): BelongsTo
    {
        return $this->belongsTo(Karyawan::class, 'ke_id');
    }
}
