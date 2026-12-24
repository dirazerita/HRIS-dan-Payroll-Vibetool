<?php

namespace App\Models;

use App\Dukungan\Tanggal;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SiklusKinerja extends Dasar
{
    protected $table = 'siklus_kinerja';

    protected function casts(): array
    {
        return [
            'mulai' => Tanggal::class,
            'selesai' => Tanggal::class,
            'bobot_kpi' => 'integer',
            'bobot_kompetensi' => 'integer',
            'bobot_perilaku' => 'integer',
            'pakai_360' => 'boolean',
            'pertanyaan' => 'array',
        ];
    }

    public function kpi(): HasMany
    {
        return $this->hasMany(Kpi::class, 'siklus_kinerja_id');
    }

    public function penilaian(): HasMany
    {
        return $this->hasMany(Penilaian::class, 'siklus_kinerja_id');
    }

    public function hasilKinerja(): HasMany
    {
        return $this->hasMany(HasilKinerja::class, 'siklus_kinerja_id');
    }
}
