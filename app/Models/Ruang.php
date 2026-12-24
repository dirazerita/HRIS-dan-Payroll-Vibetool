<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Ruang extends Dasar
{
    protected $table = 'ruang';

    protected function casts(): array
    {
        return [
            'kapasitas' => 'integer',
            'aktif' => 'boolean',
        ];
    }

    public function lokasi(): BelongsTo
    {
        return $this->belongsTo(Lokasi::class, 'lokasi_id');
    }

    public function pesanRuang(): HasMany
    {
        return $this->hasMany(PesanRuang::class, 'ruang_id');
    }
}
