<?php

namespace App\Models;

use App\Dukungan\Tanggal;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Aset extends Dasar
{
    protected $table = 'aset';

    protected function casts(): array
    {
        return [
            'tanggal_beli' => Tanggal::class,
            'nilai_beli' => 'integer',
            'umur_bulan' => 'integer',
        ];
    }

    public function perusahaan(): BelongsTo
    {
        return $this->belongsTo(Perusahaan::class, 'perusahaan_id');
    }

    public function pemegang(): BelongsTo
    {
        return $this->belongsTo(Karyawan::class, 'pemegang_id');
    }

    public function serahAset(): HasMany
    {
        return $this->hasMany(SerahAset::class, 'aset_id');
    }
}
