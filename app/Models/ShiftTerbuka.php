<?php

namespace App\Models;

use App\Dukungan\Tanggal;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ShiftTerbuka extends Dasar
{
    protected $table = 'shift_terbuka';

    protected function casts(): array
    {
        return [
            'tanggal' => Tanggal::class,
            'kebutuhan' => 'integer',
            'insentif' => 'integer',
        ];
    }

    public function shift(): BelongsTo
    {
        return $this->belongsTo(Shift::class, 'shift_id');
    }

    public function lokasi(): BelongsTo
    {
        return $this->belongsTo(Lokasi::class, 'lokasi_id');
    }

    public function shiftTerbukaAmbil(): HasMany
    {
        return $this->hasMany(ShiftTerbukaAmbil::class, 'shift_terbuka_id');
    }
}
