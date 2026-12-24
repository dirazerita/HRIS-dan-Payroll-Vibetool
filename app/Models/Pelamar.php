<?php

namespace App\Models;

use App\Dukungan\Tanggal;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Pelamar extends Dasar
{
    protected $table = 'pelamar';

    protected function casts(): array
    {
        return [
            'pengalaman_tahun' => 'integer',
            'bank_talenta' => 'boolean',
            'persetujuan_data' => 'datetime',
            'hapus_setelah' => Tanggal::class,
        ];
    }

    public function lamaran(): HasMany
    {
        return $this->hasMany(Lamaran::class, 'pelamar_id');
    }
}
