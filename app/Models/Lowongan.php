<?php

namespace App\Models;

use App\Dukungan\Tanggal;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Lowongan extends Dasar
{
    protected $table = 'lowongan';

    protected function casts(): array
    {
        return [
            'gaji_min' => 'integer',
            'gaji_maks' => 'integer',
            'tampil_gaji' => 'boolean',
            'kuota' => 'integer',
            'tutup' => Tanggal::class,
        ];
    }

    public function perusahaan(): BelongsTo
    {
        return $this->belongsTo(Perusahaan::class, 'perusahaan_id');
    }

    public function permintaanTk(): BelongsTo
    {
        return $this->belongsTo(PermintaanTk::class, 'permintaan_tk_id');
    }

    public function departemen(): BelongsTo
    {
        return $this->belongsTo(Departemen::class, 'departemen_id');
    }

    public function jabatan(): BelongsTo
    {
        return $this->belongsTo(Jabatan::class, 'jabatan_id');
    }

    public function lamaran(): HasMany
    {
        return $this->hasMany(Lamaran::class, 'lowongan_id');
    }

    public function minatInternal(): HasMany
    {
        return $this->hasMany(MinatInternal::class, 'lowongan_id');
    }
}
