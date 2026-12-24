<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class IkutSurvei extends Dasar
{
    protected $table = 'ikut_survei';

    public function survei(): BelongsTo
    {
        return $this->belongsTo(Survei::class, 'survei_id');
    }

    public function karyawan(): BelongsTo
    {
        return $this->belongsTo(Karyawan::class, 'karyawan_id');
    }
}
