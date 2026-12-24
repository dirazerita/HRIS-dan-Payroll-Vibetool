<?php

namespace App\Models;

class Otomasi extends Dasar
{
    protected $table = 'otomasi';

    protected function casts(): array
    {
        return [
            'syarat' => 'array',
            'aksi' => 'array',
            'aktif' => 'boolean',
            'terakhir_jalan' => 'datetime',
            'jumlah_jalan' => 'integer',
        ];
    }
}
