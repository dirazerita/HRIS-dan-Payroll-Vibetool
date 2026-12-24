<?php

namespace App\Models;

use App\Dukungan\Tanggal;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Survei extends Dasar
{
    protected $table = 'survei';

    protected function casts(): array
    {
        return [
            'anonim' => 'boolean',
            'pertanyaan' => 'array',
            'mulai' => Tanggal::class,
            'selesai' => Tanggal::class,
            'min_jawaban' => 'integer',
        ];
    }

    public function ikutSurvei(): HasMany
    {
        return $this->hasMany(IkutSurvei::class, 'survei_id');
    }

    public function jawabanSurvei(): HasMany
    {
        return $this->hasMany(JawabanSurvei::class, 'survei_id');
    }
}
