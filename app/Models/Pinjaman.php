<?php

namespace App\Models;

use App\Dukungan\Tanggal;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Pinjaman extends Dasar
{
    protected $table = 'pinjaman';

    protected function casts(): array
    {
        return [
            'jumlah' => 'integer',
            'bunga_persen' => 'float',
            'tenor' => 'integer',
            'angsuran' => 'integer',
            'mulai_potong' => Tanggal::class,
            'sisa' => 'integer',
            'dicairkan_pada' => Tanggal::class,
        ];
    }

    public function karyawan(): BelongsTo
    {
        return $this->belongsTo(Karyawan::class, 'karyawan_id');
    }

    public function daftarAngsuran(): HasMany
    {
        return $this->hasMany(Angsuran::class, 'pinjaman_id');
    }
}
