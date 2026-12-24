<?php

namespace App\Models;

class AlurPersetujuan extends Dasar
{
    protected $table = 'alur_persetujuan';

    protected function casts(): array
    {
        return [
            'langkah' => 'array',
            'batas_jam' => 'integer',
            'aktif' => 'boolean',
        ];
    }
}
