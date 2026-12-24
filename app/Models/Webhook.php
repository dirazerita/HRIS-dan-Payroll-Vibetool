<?php

namespace App\Models;

class Webhook extends Dasar
{
    protected $table = 'webhook';

    protected function casts(): array
    {
        return [
            'peristiwa' => 'array',
            'rahasia' => 'encrypted',
            'aktif' => 'boolean',
            'terakhir_kirim' => 'datetime',
        ];
    }
}
