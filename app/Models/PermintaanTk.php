<?php

namespace App\Models;

use App\Dukungan\Tanggal;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PermintaanTk extends Dasar
{
    protected $table = 'permintaan_tk';

    protected function casts(): array
    {
        return [
            'jumlah' => 'integer',
            'dibutuhkan' => Tanggal::class,
            'gaji_min' => 'integer',
            'gaji_maks' => 'integer',
        ];
    }

    public function karyawan(): BelongsTo
    {
        return $this->belongsTo(Karyawan::class, 'karyawan_id');
    }

    public function departemen(): BelongsTo
    {
        return $this->belongsTo(Departemen::class, 'departemen_id');
    }

    public function jabatan(): BelongsTo
    {
        return $this->belongsTo(Jabatan::class, 'jabatan_id');
    }

    public function lowongan(): HasMany
    {
        return $this->hasMany(Lowongan::class, 'permintaan_tk_id');
    }
}
