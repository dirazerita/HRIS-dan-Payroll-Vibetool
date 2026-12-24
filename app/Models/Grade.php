<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

class Grade extends Dasar
{
    protected $table = 'grade';

    protected function casts(): array
    {
        return [
            'urutan' => 'integer',
            'upah_min' => 'integer',
            'upah_tengah' => 'integer',
            'upah_maks' => 'integer',
        ];
    }

    public function jabatan(): HasMany
    {
        return $this->hasMany(Jabatan::class, 'grade_id');
    }
}
