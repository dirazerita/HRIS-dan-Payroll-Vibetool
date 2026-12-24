<?php

namespace App\Models;

use App\Dukungan\Tanggal;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PenyelesaianAkhir extends Dasar
{
    protected $table = 'penyelesaian_akhir';

    protected function casts(): array
    {
        return [
            'tanggal' => Tanggal::class,
            'rincian' => 'array',
            'total' => 'integer',
            'pph' => 'integer',
            'bersih' => 'integer',
        ];
    }

    public function karyawan(): BelongsTo
    {
        return $this->belongsTo(Karyawan::class, 'karyawan_id');
    }

    public function disetujuiOleh(): BelongsTo
    {
        return $this->belongsTo(User::class, 'disetujui_oleh');
    }
}
