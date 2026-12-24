<?php

namespace App\Models;

class PesanKeluar extends Dasar
{
    protected $table = 'pesan_keluar';

    protected function casts(): array
    {
        return [
            'dikirim_pada' => 'datetime',
        ];
    }
}
