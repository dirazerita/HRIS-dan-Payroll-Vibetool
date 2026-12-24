<?php

namespace App\Models;

use App\Dukungan\Tanggal;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Pengembangan extends Dasar
{
    protected $table = 'pengembangan';

    protected function casts(): array
    {
        return [
            'tenggat' => Tanggal::class,
            'kemajuan' => 'integer',
        ];
    }

    public function karyawan(): BelongsTo
    {
        return $this->belongsTo(Karyawan::class, 'karyawan_id');
    }

    public function kompetensi(): BelongsTo
    {
        return $this->belongsTo(Kompetensi::class, 'kompetensi_id');
    }

    public function mentor(): BelongsTo
    {
        return $this->belongsTo(Karyawan::class, 'mentor_id');
    }
}
