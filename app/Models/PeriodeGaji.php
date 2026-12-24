<?php

namespace App\Models;

use App\Dukungan\Tanggal;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PeriodeGaji extends Dasar
{
    protected $table = 'periode_gaji';

    protected function casts(): array
    {
        return [
            'tahun' => 'integer',
            'bulan' => 'integer',
            'mulai' => Tanggal::class,
            'selesai' => Tanggal::class,
            'tanggal_bayar' => Tanggal::class,
            'tanggal_acuan' => Tanggal::class,
            'kurs' => 'float',
            'dihitung_pada' => 'datetime',
            'disetujui_pada' => 'datetime',
            'dibayar_pada' => 'datetime',
            'terbit' => 'boolean',
            'simulasi' => 'boolean',
        ];
    }

    public function perusahaan(): BelongsTo
    {
        return $this->belongsTo(Perusahaan::class, 'perusahaan_id');
    }

    public function kelompokGaji(): BelongsTo
    {
        return $this->belongsTo(KelompokGaji::class, 'kelompok_gaji_id');
    }

    public function diajukanOleh(): BelongsTo
    {
        return $this->belongsTo(User::class, 'diajukan_oleh');
    }

    public function disetujuiOleh(): BelongsTo
    {
        return $this->belongsTo(User::class, 'disetujui_oleh');
    }

    public function dibayarOleh(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dibayar_oleh');
    }

    public function slipGaji(): HasMany
    {
        return $this->hasMany(SlipGaji::class, 'periode_gaji_id');
    }

    public function penghasilanLain(): HasMany
    {
        return $this->hasMany(PenghasilanLain::class, 'periode_gaji_id');
    }

    public function hasilBorongan(): HasMany
    {
        return $this->hasMany(HasilBorongan::class, 'periode_gaji_id');
    }

    public function natura(): HasMany
    {
        return $this->hasMany(Natura::class, 'periode_gaji_id');
    }

    public function angsuran(): HasMany
    {
        return $this->hasMany(Angsuran::class, 'periode_gaji_id');
    }

    public function klaim(): HasMany
    {
        return $this->hasMany(Klaim::class, 'periode_gaji_id');
    }

    public function gajiDiMuka(): HasMany
    {
        return $this->hasMany(GajiDiMuka::class, 'periode_gaji_id');
    }
}
