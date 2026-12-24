<?php

namespace App\Http\Controllers;

use App\Dukungan\Lingkup;
use App\Layanan\AlurPengajuan;
use App\Layanan\SiarPengumuman;
use App\Models\Absensi;
use App\Models\Dasar;
use App\Models\Persetujuan;
use App\Modul\Modul;
use Illuminate\Support\Facades\Storage;

/** Semua berkas ada di penyimpanan privat dan hanya keluar lewat pemeriksaan izin di sini. */
class BerkasController extends Controller
{
    public function modul(string $kunci, int $id, string $kolom)
    {
        $m = Modul::ambil($kunci);
        $k = $m->kolom[$kolom] ?? abort(404);
        abort_unless(in_array($k->tipe, ['berkas', 'gambar'], true), 404);
        $x = $m->model::findOrFail($id);
        abort_unless($this->boleh($m, $x, $kunci), 404);

        return $this->kirim($x->$kolom);
    }

    private function boleh(Modul $m, Dasar $x, string $kunci): bool
    {
        $u = $this->u();
        if ($u->bisa($m->izin) && $m->kueri($u)->whereKey($x->id)->exists()) {
            return true;
        }
        $kid = $kunci === 'karyawan' ? $x->id : $x->karyawan_id;
        if ($kunci === 'karyawan' && $u->karyawan && $x->perusahaan_id === $u->karyawan->perusahaan_id) {
            return true; // foto profil terlihat di direktori rekan kerja
        }
        if ($kid && $kid === $u->karyawan_id) {
            return empty($x->rahasia);
        }
        if (isset(AlurPengajuan::JENIS[$kunci])) {
            return Persetujuan::where('jenis', $kunci)->where('objek_id', $x->id)->where(fn ($q) => $q->where('penyetuju_id', (int) $u->karyawan_id)->orWhere('peran_id', $u->peran_id))->exists();
        }

        return match ($kunci) {
            'pengumuman' => $u->karyawan && SiarPengumuman::untuk($u->karyawan)->whereKey($x->id)->exists(),
            'artikel' => $x->terbit, 'materi' => $x->kursus?->status === 'terbit', 'kursus' => $x->status === 'terbit', 'perusahaan' => $u->karyawan?->perusahaan_id === $x->id,
            default => false,
        };
    }

    public function absen(int $id, string $kolom)
    {
        abort_unless(in_array($kolom, ['masuk_foto', 'pulang_foto'], true), 404);
        $a = Absensi::findOrFail($id);
        $u = $this->u();
        abort_unless($a->karyawan_id === $u->karyawan_id || ($u->bisa('kehadiran') && Lingkup::boleh($u, $a->karyawan_id)), 404);

        return $this->kirim($a->$kolom);
    }

    private function kirim(?string $jalur)
    {
        abort_unless($jalur && Storage::disk('local')->exists($jalur), 404);
        $aman = in_array(strtolower(pathinfo($jalur, PATHINFO_EXTENSION)), ['jpg', 'jpeg', 'png', 'webp', 'pdf'], true);

        return Storage::disk('local')->response($jalur, basename($jalur), ['Cache-Control' => 'private, max-age=600', 'X-Content-Type-Options' => 'nosniff', 'Content-Security-Policy' => "default-src 'none'; img-src 'self'; style-src 'unsafe-inline'; sandbox"], $aman ? 'inline' : 'attachment');
    }
}
