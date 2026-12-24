<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

class Tes extends Dasar
{
    protected $table = 'tes';

    protected function casts(): array
    {
        return [
            'durasi_menit' => 'integer',
            'nilai_lulus' => 'integer',
            'soal' => 'array',
            'aktif' => 'boolean',
        ];
    }

    public function hasilTes(): HasMany
    {
        return $this->hasMany(HasilTes::class, 'tes_id');
    }
}
