<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InsidenK3 extends Dasar
{
    protected $table = 'insiden_k3';

    protected function casts(): array
    {
        return [
            'waktu' => 'datetime',
            'hari_hilang' => 'integer',
            'lapor_bpjs' => 'boolean',
        ];
    }

    public function karyawan(): BelongsTo
    {
        return $this->belongsTo(Karyawan::class, 'karyawan_id');
    }
}
