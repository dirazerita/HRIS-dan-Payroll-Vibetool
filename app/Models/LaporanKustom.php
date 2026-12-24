<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LaporanKustom extends Dasar
{
    protected $table = 'laporan_kustom';

    protected function casts(): array
    {
        return [
            'kolom' => 'array',
            'saring' => 'array',
            'terakhir_kirim' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
