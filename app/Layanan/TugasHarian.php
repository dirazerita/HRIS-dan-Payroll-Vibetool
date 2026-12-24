<?php

namespace App\Layanan;

use App\Dukungan\Lingkup;
use App\Models\Absensi;
use App\Models\DaftarTugas;
use App\Models\DaftarTugasButir;
use App\Models\DaftarTugasTemplat;
use App\Models\DokumenKaryawan;
use App\Models\JejakLokasi;
use App\Models\Karyawan;
use App\Models\Kendaraan;
use App\Models\Kontrak;
use App\Models\Pelamar;
use App\Models\Pengaturan;
use App\Models\RiwayatKarier;
use App\Models\Sertifikat;
use App\Models\Tiket;
use App\Models\User;
use App\Penggajian\Regulasi;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/** Pekerjaan penjadwal: pengingat, perubahan karier yang mulai berlaku, dan pembersihan data. */
class TugasHarian
{
    public static function jalankan(): array
    {
        return [
            'karier' => self::terapkanKarier(),
            'keluar' => self::nonaktifkanYangKeluar(),
            'pengingat' => self::pengingat(),
            'cuti' => PengelolaCuti::berikanJatah((int) now()->year),
            'pulang' => Kehadiran::pulangOtomatis(),
            'dibersihkan' => self::bersihkan(),
        ];
    }

    public static function terapkanKarier(): int
    {
        $n = 0;
        foreach (RiwayatKarier::where('diterapkan', false)->where('berlaku', '<=', today()->toDateString())->oldest('berlaku')->get() as $r) {
            self::terapkan($r);
            $n++;
        }

        return $n;
    }

    public static function terapkan(RiwayatKarier $r): void
    {
        DB::transaction(function () use ($r) {
            $k = $r->karyawan;
            $r->update(['diterapkan' => true, 'gaji_lama' => $r->gaji_lama ?: $k->gaji_pokok]);
            $k->update(array_filter(['departemen_id' => $r->departemen_id, 'jabatan_id' => $r->jabatan_id, 'lokasi_id' => $r->lokasi_id, 'atasan_id' => $r->atasan_id, 'gaji_pokok' => $r->gaji_baru ?: null]));
            Pemberitahuan::kirim($k, 'Perubahan jabatan atau penempatan berlaku '.tgl($r->berlaku), $r->alasan, '/saya/profil');
        });
    }

    private static function nonaktifkanYangKeluar(): int
    {
        $n = 0;
        foreach (Karyawan::where('status', 'aktif')->whereNotNull('tanggal_keluar')->where('tanggal_keluar', '<', today()->toDateString())->get() as $k) {
            $k->update(['status' => 'keluar']);
            User::where('karyawan_id', $k->id)->get()->each->update(['aktif' => false]);
            Otomasi::picu('karyawan.keluar', ['karyawan_id' => $k->id]);
            $n++;
        }

        return $n;
    }

    /** Hal yang perlu diurus dalam waktu dekat, dipakai beranda HR dan pengingat harian. */
    public static function mendekat(int $hari = 45, ?User $u = null): array
    {
        $batas = today()->addDays($hari)->toDateString();
        $kini = today()->toDateString();
        $batasi = fn ($q) => $u ? Lingkup::terapkan($q, $u) : $q;
        $aktif = fn ($q) => $q->where('status', 'aktif');

        return [
            'kontrak' => $batasi(Kontrak::with('karyawan')->whereHas('karyawan', $aktif)->where('status', 'aktif')->whereNotNull('selesai')->whereBetween('selesai', [$kini, $batas]))->orderBy('selesai')->get(),
            'percobaan' => $batasi(Karyawan::where('status', 'aktif')->whereBetween('akhir_percobaan', [$kini, $batas]))->orderBy('akhir_percobaan')->get(),
            'dokumen' => $batasi(DokumenKaryawan::with('karyawan')->whereHas('karyawan', $aktif)->whereBetween('kedaluwarsa', [$kini, $batas]))->orderBy('kedaluwarsa')->get(),
            'sertifikat' => $batasi(Sertifikat::with('karyawan')->whereHas('karyawan', $aktif)->whereBetween('kedaluwarsa', [$kini, $batas]))->orderBy('kedaluwarsa')->get(),
        ];
    }

    private static function pengingat(): int
    {
        $n = 0;
        $pada = [30, 14, 7, 1];
        $d = self::mendekat(30);
        foreach ($d['kontrak'] as $x) {
            $sisa = (int) today()->diffInDays($x->selesai);
            if (in_array($sisa, $pada, true)) {
                $batas = Regulasi::pada(today())->ambil('pkwt', 'pemberitahuan_hari');
                Pemberitahuan::kePengelola('karyawan', "Kontrak {$x->karyawan->nama} habis ".tgl($x->selesai), $batas ? "Bila diperpanjang, beri tahu tertulis paling lambat {$batas} hari sebelumnya." : null, "/karyawan/{$x->karyawan_id}", $x->karyawan->perusahaan_id);
                Otomasi::picu('kontrak.segera_habis', ['karyawan_id' => $x->karyawan_id, 'sisa_hari' => $sisa]);
                $n++;
            }
        }
        foreach ($d['percobaan'] as $x) {
            if (in_array((int) today()->diffInDays($x->akhir_percobaan), $pada, true)) {
                Pemberitahuan::kirim($x->atasan, "Masa percobaan {$x->nama} selesai ".tgl($x->akhir_percobaan), 'Beri penilaian sebelum tanggal itu.', "/karyawan/{$x->id}");
                Otomasi::picu('percobaan.segera_habis', ['karyawan_id' => $x->id]);
                $n++;
            }
        }
        foreach ([...$d['dokumen'], ...$d['sertifikat']] as $x) {
            if (in_array((int) today()->diffInDays($x->kedaluwarsa), $pada, true)) {
                Pemberitahuan::kirim($x->karyawan, "{$x->nama} kedaluwarsa ".tgl($x->kedaluwarsa), 'Siapkan perpanjangannya.', '/saya/profil', true);
                Otomasi::picu('dokumen.kedaluwarsa', ['karyawan_id' => $x->karyawan_id, 'dokumen' => $x->nama]);
                $n++;
            }
        }
        foreach (Kendaraan::whereIn('pajak_sampai', array_map(fn ($h) => today()->addDays($h)->toDateString(), $pada))->get() as $x) {
            Pemberitahuan::kePengelola('operasional', "Pajak {$x->nama} ({$x->nomor_polisi}) habis ".tgl($x->pajak_sampai), null, '/m/kendaraan');
            $n++;
        }

        return $n;
    }

    /** Data pribadi yang sudah lewat masa simpannya dihapus sesuai pengaturan. */
    public static function bersihkan(): int
    {
        $n = JejakLokasi::where('waktu', '<', now()->subDays((int) Pengaturan::ambil('hapus_jejak_hari')))->delete();
        $bulan = (int) Pengaturan::ambil('hapus_foto_absen_bulan');
        if ($bulan > 0) {
            foreach (Absensi::where('tanggal', '<', today()->subMonths($bulan)->toDateString())->where(fn ($q) => $q->whereNotNull('masuk_foto')->orWhereNotNull('pulang_foto'))->limit(500)->get() as $a) {
                Storage::disk('local')->delete(array_filter([$a->masuk_foto, $a->pulang_foto]));
                $a->forceFill(['masuk_foto' => null, 'pulang_foto' => null])->saveQuietly();
                $n++;
            }
        }
        foreach (Pelamar::where('hapus_setelah', '<', today()->toDateString())->where('bank_talenta', false)->whereDoesntHave('lamaran', fn ($q) => $q->whereNotIn('tahap', ['ditolak', 'mundur']))->limit(200)->get() as $p) {
            if ($p->cv) {
                Storage::disk('local')->delete($p->cv);
            }
            $p->delete();
            $n++;
        }

        return $n;
    }

    public static function buatDaftarTugas(Karyawan $k, string $jenis, CarbonInterface|string $mulai): ?DaftarTugas
    {
        $t = DaftarTugasTemplat::where('jenis', $jenis)->first();
        if (! $t || DaftarTugas::where('karyawan_id', $k->id)->where('jenis', $jenis)->where('status', 'berjalan')->exists()) {
            return null;
        }
        $d = DaftarTugas::create(['karyawan_id' => $k->id, 'templat_id' => $t->id, 'nama' => $t->nama, 'jenis' => $jenis, 'mulai' => Carbon::parse($mulai)->toDateString()]);
        foreach ($t->butir as $b) {
            DaftarTugasButir::create(['daftar_tugas_id' => $d->id, 'judul' => $b['judul'], 'penanggung_jawab' => $b['oleh'] ?? 'HR', 'tenggat' => Carbon::parse($mulai)->addDays((int) ($b['hari'] ?? 0))->toDateString()]);
        }

        return $d;
    }

    public static function nomorTiket(): string
    {
        return 'T'.now()->format('ym').'-'.str_pad((string) (((int) Tiket::max('id')) + 1), 4, '0', STR_PAD_LEFT);
    }
}
