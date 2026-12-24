<?php

namespace App\Models;

class KolomKustom extends Dasar
{
    protected $table = 'kolom_kustom';

    protected function casts(): array
    {
        return [
            'wajib' => 'boolean',
            'urutan' => 'integer',
        ];
    }
}
