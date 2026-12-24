<?php

namespace App\Models;

use App\Dukungan\Tanggal;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Pengumuman extends Dasar
{
    protected $table = 'pengumuman';

    protected function casts(): array
    {
        return [
            'sematkan' => 'boolean',
            'wajib_baca' => 'boolean',
            'terbit_pada' => 'datetime',
            'berakhir' => Tanggal::class,
        ];
    }

    public function perusahaan(): BelongsTo
    {
        return $this->belongsTo(Perusahaan::class, 'perusahaan_id');
    }

    public function departemen(): BelongsTo
    {
        return $this->belongsTo(Departemen::class, 'departemen_id');
    }

    public function dibuatOleh(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dibuat_oleh');
    }

    public function bacaPengumuman(): HasMany
    {
        return $this->hasMany(BacaPengumuman::class, 'pengumuman_id');
    }
}
