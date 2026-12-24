<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class IsianFormulir extends Dasar
{
    protected $table = 'isian_formulir';

    protected function casts(): array
    {
        return [
            'jawaban' => 'array',
        ];
    }

    public function formulir(): BelongsTo
    {
        return $this->belongsTo(Formulir::class, 'formulir_id');
    }

    public function karyawan(): BelongsTo
    {
        return $this->belongsTo(Karyawan::class, 'karyawan_id');
    }
}
