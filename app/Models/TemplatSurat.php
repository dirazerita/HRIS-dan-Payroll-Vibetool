<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

class TemplatSurat extends Dasar
{
    protected $table = 'templat_surat';

    public function surat(): HasMany
    {
        return $this->hasMany(Surat::class, 'templat_surat_id');
    }
}
