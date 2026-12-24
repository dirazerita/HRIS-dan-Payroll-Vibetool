<?php

namespace App\Layanan;

use App\Models\Karyawan;
use App\Models\Pengumuman;
use App\Models\User;

class SiarPengumuman
{
    public static function siarkan(Pengumuman $p): void
    {
        $id = Karyawan::where('status', 'aktif')->when($p->perusahaan_id, fn ($q) => $q->where('perusahaan_id', $p->perusahaan_id))->when($p->departemen_id, fn ($q) => $q->where('departemen_id', $p->departemen_id))->pluck('id');
        User::whereIn('karyawan_id', $id)->where('aktif', true)->get()->each(fn ($u) => Pemberitahuan::kirim($u, $p->judul, $p->kategori === 'darurat' ? 'Pengumuman darurat' : null, "/saya/pengumuman/{$p->id}", $p->kategori === 'darurat'));
    }

    /** Pengumuman yang sedang tampil untuk seorang karyawan. */
    public static function untuk(Karyawan $k)
    {
        return Pengumuman::where('terbit_pada', '<=', now())->where(fn ($q) => $q->whereNull('berakhir')->orWhere('berakhir', '>=', today()->toDateString()))
            ->where(fn ($q) => $q->whereNull('perusahaan_id')->orWhere('perusahaan_id', $k->perusahaan_id))->where(fn ($q) => $q->whereNull('departemen_id')->orWhere('departemen_id', $k->departemen_id))
            ->orderByDesc('sematkan')->orderByDesc('terbit_pada');
    }
}
