<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

class Formulir extends Dasar
{
    protected $table = 'formulir';

    protected function casts(): array
    {
        return [
            'kolom' => 'array',
            'perlu_persetujuan' => 'boolean',
            'aktif' => 'boolean',
        ];
    }

    public function isianFormulir(): HasMany
    {
        return $this->hasMany(IsianFormulir::class, 'formulir_id');
    }
}
