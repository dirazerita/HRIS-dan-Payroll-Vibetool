<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class JawabanSurvei extends Dasar
{
    protected $table = 'jawaban_survei';

    protected function casts(): array
    {
        return [
            'jawaban' => 'array',
        ];
    }

    public function survei(): BelongsTo
    {
        return $this->belongsTo(Survei::class, 'survei_id');
    }

    public function departemen(): BelongsTo
    {
        return $this->belongsTo(Departemen::class, 'departemen_id');
    }

    public function karyawan(): BelongsTo
    {
        return $this->belongsTo(Karyawan::class, 'karyawan_id');
    }
}
