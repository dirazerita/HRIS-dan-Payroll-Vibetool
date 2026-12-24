<?php

namespace App\Http\Controllers;

use App\Dukungan\Lingkup;
use App\Models\Karyawan;
use App\Models\User;

abstract class Controller
{
    protected function u(): User
    {
        return auth()->user();
    }

    protected function harus(string $izin, string $tingkat = 'lihat'): void
    {
        abort_unless($this->u()->bisa($izin, $tingkat), 403, 'Peran Anda tidak punya akses ke halaman ini.');
    }

    /** Halaman yang menampilkan data seluruh perusahaan, bukan hanya tim. */
    protected function harusSemua(): void
    {
        abort_unless($this->u()->lingkup() === 'semua', 403, 'Halaman ini hanya untuk peran dengan akses seluruh karyawan.');
    }

    protected function dalamLingkup(Karyawan|int $k): Karyawan
    {
        $k = $k instanceof Karyawan ? $k : Karyawan::findOrFail($k);
        abort_unless(Lingkup::boleh($this->u(), $k->id), 404);

        return $k;
    }

    protected function harusPerusahaan(?int $id): void
    {
        $a = $this->u()->perusahaan_akses;
        abort_if($a && $id && ! in_array($id, $a), 404);
    }
}
