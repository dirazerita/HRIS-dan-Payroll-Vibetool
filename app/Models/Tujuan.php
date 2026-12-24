<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Tujuan extends Dasar
{
    protected $table = 'tujuan';

    public function induk(): BelongsTo
    {
        return $this->belongsTo(Tujuan::class, 'induk_id');
    }

    public function karyawan(): BelongsTo
    {
        return $this->belongsTo(Karyawan::class, 'karyawan_id');
    }

    public function departemen(): BelongsTo
    {
        return $this->belongsTo(Departemen::class, 'departemen_id');
    }

    public function hasilKunci(): HasMany
    {
        return $this->hasMany(HasilKunci::class, 'tujuan_id');
    }
}
