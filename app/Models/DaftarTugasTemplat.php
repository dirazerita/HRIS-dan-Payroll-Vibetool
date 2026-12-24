<?php

namespace App\Models;

class DaftarTugasTemplat extends Dasar
{
    protected $table = 'daftar_tugas_templat';

    protected function casts(): array
    {
        return [
            'butir' => 'array',
        ];
    }
}
