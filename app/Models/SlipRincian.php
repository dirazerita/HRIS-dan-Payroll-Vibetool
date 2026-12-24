<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SlipRincian extends Dasar
{
    protected $table = 'slip_rincian';

    protected function casts(): array
    {
        return [
            'nominal' => 'integer',
            'kena_pajak' => 'boolean',
            'urutan' => 'integer',
        ];
    }

    public function slipGaji(): BelongsTo
    {
        return $this->belongsTo(SlipGaji::class, 'slip_gaji_id');
    }
}
