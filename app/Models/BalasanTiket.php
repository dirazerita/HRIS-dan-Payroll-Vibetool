<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BalasanTiket extends Dasar
{
    protected $table = 'balasan_tiket';

    protected function casts(): array
    {
        return [
            'internal' => 'boolean',
        ];
    }

    public function tiket(): BelongsTo
    {
        return $this->belongsTo(Tiket::class, 'tiket_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
