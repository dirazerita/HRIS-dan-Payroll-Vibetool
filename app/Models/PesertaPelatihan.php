<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PesertaPelatihan extends Dasar
{
    protected $table = 'peserta_pelatihan';

    protected function casts(): array
    {
        return [
            'nilai_awal' => 'integer',
            'nilai_akhir' => 'integer',
            'kepuasan' => 'integer',
        ];
    }

    public function pelatihan(): BelongsTo
    {
        return $this->belongsTo(Pelatihan::class, 'pelatihan_id');
    }

    public function karyawan(): BelongsTo
    {
        return $this->belongsTo(Karyawan::class, 'karyawan_id');
    }
}
