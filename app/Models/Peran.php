<?php

namespace App\Models;

class Peran extends Dasar
{
    protected $table = 'peran';

    /** Kunci izin dan namanya di layar. */
    public const IZIN = [
        'karyawan' => 'Data karyawan', 'organisasi' => 'Perusahaan dan organisasi', 'kehadiran' => 'Kehadiran dan jadwal', 'cuti' => 'Cuti dan izin', 'gaji' => 'Gaji dan pajak',
        'gaji_setujui' => 'Menyetujui dan membayar gaji', 'keuangan' => 'Klaim, pinjaman, perjalanan', 'rekrutmen' => 'Rekrutmen', 'kinerja' => 'Kinerja', 'pelatihan' => 'Pelatihan',
        'keterlibatan' => 'Pengumuman, survei, tiket', 'pelanggaran' => 'Laporan pelanggaran', 'operasional' => 'Operasional kantor', 'laporan' => 'Laporan dan analitik', 'pengaturan' => 'Pengaturan sistem', 'audit' => 'Log audit',
    ];

    protected function casts(): array
    {
        return ['izin' => 'array', 'bawaan' => 'boolean'];
    }
}
