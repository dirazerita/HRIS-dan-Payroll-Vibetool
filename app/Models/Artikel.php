<?php

namespace App\Models;

use App\Dukungan\Tanggal;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Artikel extends Dasar
{
    protected $table = 'artikel';

    protected function casts(): array
    {
        return [
            'berlaku' => Tanggal::class,
            'wajib_setuju' => 'boolean',
            'terbit' => 'boolean',
        ];
    }

    public function setujuArtikel(): HasMany
    {
        return $this->hasMany(SetujuArtikel::class, 'artikel_id');
    }
}
