<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UmpanBalik extends Dasar
{
    protected $table = 'umpan_balik';

    protected function casts(): array
    {
        return [
            'terbuka' => 'boolean',
            'poin' => 'integer',
        ];
    }

    public function dari(): BelongsTo
    {
        return $this->belongsTo(Karyawan::class, 'dari_id');
    }

    public function ke(): BelongsTo
    {
        return $this->belongsTo(Karyawan::class, 'ke_id');
    }
}
