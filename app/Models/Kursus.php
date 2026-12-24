<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

class Kursus extends Dasar
{
    protected $table = 'kursus';

    protected function casts(): array
    {
        return [
            'wajib' => 'boolean',
            'durasi_menit' => 'integer',
            'nilai_lulus' => 'integer',
            'soal' => 'array',
            'masa_berlaku_bulan' => 'integer',
        ];
    }

    public function materi(): HasMany
    {
        return $this->hasMany(Materi::class, 'kursus_id');
    }

    public function kemajuanKursus(): HasMany
    {
        return $this->hasMany(KemajuanKursus::class, 'kursus_id');
    }
}
