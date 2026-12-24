<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Lamaran extends Dasar
{
    protected $table = 'lamaran';

    protected function casts(): array
    {
        return [
            'skor' => 'float',
            'skor_rincian' => 'array',
            'gaji_harapan' => 'integer',
            'masuk_tahap_pada' => 'datetime',
        ];
    }

    public function lowongan(): BelongsTo
    {
        return $this->belongsTo(Lowongan::class, 'lowongan_id');
    }

    public function pelamar(): BelongsTo
    {
        return $this->belongsTo(Pelamar::class, 'pelamar_id');
    }

    public function perujuk(): BelongsTo
    {
        return $this->belongsTo(Karyawan::class, 'perujuk_id');
    }

    public function karyawan(): BelongsTo
    {
        return $this->belongsTo(Karyawan::class, 'karyawan_id');
    }

    public function wawancara(): HasMany
    {
        return $this->hasMany(Wawancara::class, 'lamaran_id');
    }

    public function hasilTes(): HasMany
    {
        return $this->hasMany(HasilTes::class, 'lamaran_id');
    }

    public function penawaran(): HasMany
    {
        return $this->hasMany(Penawaran::class, 'lamaran_id');
    }
}
