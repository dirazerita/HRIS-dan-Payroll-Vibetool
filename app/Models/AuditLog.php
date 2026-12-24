<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AuditLog extends Dasar
{
    protected $table = 'audit_log';

    protected function casts(): array
    {
        return [
            'objek_id' => 'integer',
            'sebelum' => 'array',
            'sesudah' => 'array',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
