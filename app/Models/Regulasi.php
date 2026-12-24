<?php

namespace App\Models;

use App\Dukungan\Tanggal;

class Regulasi extends Dasar
{
    protected $table = 'regulasi';

    protected function casts(): array
    {
        return [
            'berlaku' => Tanggal::class,
            'sampai' => Tanggal::class,
            'nilai' => 'array',
        ];
    }
}
