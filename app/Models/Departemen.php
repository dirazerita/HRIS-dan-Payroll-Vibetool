<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Departemen extends Dasar
{
    protected $table = 'departemen';

    protected function casts(): array
    {
        return [
            'kepala_id' => 'integer',
            'anggaran_biaya' => 'integer',
        ];
    }

    public function perusahaan(): BelongsTo
    {
        return $this->belongsTo(Perusahaan::class, 'perusahaan_id');
    }

    public function induk(): BelongsTo
    {
        return $this->belongsTo(Departemen::class, 'induk_id');
    }

    public function pusatBiaya(): BelongsTo
    {
        return $this->belongsTo(PusatBiaya::class, 'pusat_biaya_id');
    }

    public function posisi(): HasMany
    {
        return $this->hasMany(Posisi::class, 'departemen_id');
    }

    public function karyawan(): HasMany
    {
        return $this->hasMany(Karyawan::class, 'departemen_id');
    }

    public function riwayatKarier(): HasMany
    {
        return $this->hasMany(RiwayatKarier::class, 'departemen_id');
    }

    public function tanggalBlokirCuti(): HasMany
    {
        return $this->hasMany(TanggalBlokirCuti::class, 'departemen_id');
    }

    public function permintaanTk(): HasMany
    {
        return $this->hasMany(PermintaanTk::class, 'departemen_id');
    }

    public function lowongan(): HasMany
    {
        return $this->hasMany(Lowongan::class, 'departemen_id');
    }

    public function tujuan(): HasMany
    {
        return $this->hasMany(Tujuan::class, 'departemen_id');
    }

    public function pengumuman(): HasMany
    {
        return $this->hasMany(Pengumuman::class, 'departemen_id');
    }

    public function jawabanSurvei(): HasMany
    {
        return $this->hasMany(JawabanSurvei::class, 'departemen_id');
    }

    public function kepala(): BelongsTo
    {
        return $this->belongsTo(Karyawan::class, 'kepala_id');
    }
}
