<?php

namespace App\Models;

use App\Dukungan\Tanggal;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Tugas extends Dasar
{
    protected $table = 'tugas';

    protected function casts(): array
    {
        return [
            'tenggat' => Tanggal::class,
            'urutan' => 'integer',
        ];
    }

    public function proyek(): BelongsTo
    {
        return $this->belongsTo(Proyek::class, 'proyek_id');
    }

    public function karyawan(): BelongsTo
    {
        return $this->belongsTo(Karyawan::class, 'karyawan_id');
    }

    public function lembarWaktu(): HasMany
    {
        return $this->hasMany(LembarWaktu::class, 'tugas_id');
    }
}
