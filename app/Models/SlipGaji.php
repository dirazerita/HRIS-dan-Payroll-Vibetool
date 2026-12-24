<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SlipGaji extends Dasar
{
    protected $table = 'slip_gaji';

    protected function casts(): array
    {
        return [
            'hari_kerja' => 'float',
            'hari_hadir' => 'float',
            'hari_alpa' => 'float',
            'hari_cuti' => 'float',
            'jam_lembur' => 'float',
            'pendapatan' => 'integer',
            'potongan' => 'integer',
            'bruto_pajak' => 'integer',
            'iuran_pensiun' => 'integer',
            'zakat' => 'integer',
            'pph' => 'integer',
            'pph_dtp' => 'integer',
            'tunjangan_pajak' => 'integer',
            'tarif_ter' => 'float',
            'masa_terakhir' => 'boolean',
            'bersih' => 'integer',
            'biaya_perusahaan' => 'integer',
            'ditahan' => 'boolean',
            'hitungan' => 'array',
            'peringatan' => 'array',
            'diterima_pada' => 'datetime',
        ];
    }

    public function periodeGaji(): BelongsTo
    {
        return $this->belongsTo(PeriodeGaji::class, 'periode_gaji_id');
    }

    public function karyawan(): BelongsTo
    {
        return $this->belongsTo(Karyawan::class, 'karyawan_id');
    }

    public function slipRincian(): HasMany
    {
        return $this->hasMany(SlipRincian::class, 'slip_gaji_id');
    }
}
