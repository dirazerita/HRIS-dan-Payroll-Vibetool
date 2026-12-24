<?php

namespace App\Models;

use App\Dukungan\Tanggal;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Pelatihan extends Dasar
{
    protected $table = 'pelatihan';

    protected function casts(): array
    {
        return [
            'mulai' => Tanggal::class,
            'selesai' => Tanggal::class,
            'biaya' => 'integer',
            'kuota' => 'integer',
        ];
    }

    public function kompetensi(): BelongsTo
    {
        return $this->belongsTo(Kompetensi::class, 'kompetensi_id');
    }

    public function pesertaPelatihan(): HasMany
    {
        return $this->hasMany(PesertaPelatihan::class, 'pelatihan_id');
    }
}
