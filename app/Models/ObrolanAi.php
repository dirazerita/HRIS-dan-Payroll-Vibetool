<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ObrolanAi extends Dasar
{
    protected $table = 'obrolan_ai';

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
