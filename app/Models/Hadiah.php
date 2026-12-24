<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

class Hadiah extends Dasar
{
    protected $table = 'hadiah';

    protected function casts(): array
    {
        return [
            'poin' => 'integer',
            'stok' => 'integer',
            'aktif' => 'boolean',
        ];
    }

    public function tukarHadiah(): HasMany
    {
        return $this->hasMany(TukarHadiah::class, 'hadiah_id');
    }
}
