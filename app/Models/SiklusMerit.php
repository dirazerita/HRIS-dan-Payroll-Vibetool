<?php

namespace App\Models;

use App\Dukungan\Tanggal;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SiklusMerit extends Dasar
{
    protected $table = 'siklus_merit';

    protected function casts(): array
    {
        return [
            'tahun' => 'integer',
            'anggaran' => 'integer',
            'matriks' => 'array',
            'berlaku' => Tanggal::class,
        ];
    }

    public function usulanMerit(): HasMany
    {
        return $this->hasMany(UsulanMerit::class, 'siklus_merit_id');
    }
}
