<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UsulanMerit extends Dasar
{
    protected $table = 'usulan_merit';

    protected function casts(): array
    {
        return [
            'nilai_kinerja' => 'float',
            'gaji_lama' => 'integer',
            'persen' => 'float',
            'gaji_baru' => 'integer',
            'diterapkan' => 'boolean',
        ];
    }

    public function siklusMerit(): BelongsTo
    {
        return $this->belongsTo(SiklusMerit::class, 'siklus_merit_id');
    }

    public function karyawan(): BelongsTo
    {
        return $this->belongsTo(Karyawan::class, 'karyawan_id');
    }
}
