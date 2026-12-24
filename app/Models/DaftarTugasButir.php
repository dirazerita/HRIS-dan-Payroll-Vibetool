<?php

namespace App\Models;

use App\Dukungan\Tanggal;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DaftarTugasButir extends Dasar
{
    protected $table = 'daftar_tugas_butir';

    protected function casts(): array
    {
        return [
            'tenggat' => Tanggal::class,
            'selesai' => 'boolean',
            'selesai_pada' => 'datetime',
        ];
    }

    public function daftarTugas(): BelongsTo
    {
        return $this->belongsTo(DaftarTugas::class, 'daftar_tugas_id');
    }

    public function selesaiOleh(): BelongsTo
    {
        return $this->belongsTo(User::class, 'selesai_oleh');
    }
}
