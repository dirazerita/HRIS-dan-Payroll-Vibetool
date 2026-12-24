<?php

namespace App\Models;

use App\Dukungan\Tanggal;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DaftarTugas extends Dasar
{
    protected $table = 'daftar_tugas';

    protected function casts(): array
    {
        return [
            'mulai' => Tanggal::class,
        ];
    }

    public function karyawan(): BelongsTo
    {
        return $this->belongsTo(Karyawan::class, 'karyawan_id');
    }

    public function templat(): BelongsTo
    {
        return $this->belongsTo(DaftarTugasTemplat::class, 'templat_id');
    }

    public function daftarTugasButir(): HasMany
    {
        return $this->hasMany(DaftarTugasButir::class, 'daftar_tugas_id');
    }
}
