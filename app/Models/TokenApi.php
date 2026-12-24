<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TokenApi extends Dasar
{
    protected $table = 'token_api';

    protected function casts(): array
    {
        return [
            'kemampuan' => 'array',
            'terakhir_pakai' => 'datetime',
            'kedaluwarsa' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
