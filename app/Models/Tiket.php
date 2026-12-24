<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Tiket extends Dasar
{
    protected $table = 'tiket';

    protected function casts(): array
    {
        return [
            'selesai_pada' => 'datetime',
            'nilai' => 'integer',
        ];
    }

    public function karyawan(): BelongsTo
    {
        return $this->belongsTo(Karyawan::class, 'karyawan_id');
    }

    public function petugas(): BelongsTo
    {
        return $this->belongsTo(User::class, 'petugas_id');
    }

    public function balasanTiket(): HasMany
    {
        return $this->hasMany(BalasanTiket::class, 'tiket_id');
    }
}
