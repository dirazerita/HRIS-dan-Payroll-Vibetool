<?php

namespace App\Models;

use App\Dukungan\Tanggal;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HariLibur extends Dasar
{
    protected $table = 'hari_libur';

    protected function casts(): array
    {
        return [
            'tanggal' => Tanggal::class,
        ];
    }

    public function perusahaan(): BelongsTo
    {
        return $this->belongsTo(Perusahaan::class, 'perusahaan_id');
    }
}
