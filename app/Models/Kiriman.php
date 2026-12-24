<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Kiriman extends Dasar
{
    protected $table = 'kiriman';

    public function karyawan(): BelongsTo
    {
        return $this->belongsTo(Karyawan::class, 'karyawan_id');
    }

    public function komentar(): HasMany
    {
        return $this->hasMany(Komentar::class, 'kiriman_id');
    }

    public function suka(): HasMany
    {
        return $this->hasMany(Suka::class, 'kiriman_id');
    }
}
