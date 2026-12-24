<?php

namespace App\Modul;

use App\Layanan\PenilaianKinerja;
use App\Layanan\TugasHarian;
use App\Models\Angsuran;
use App\Models\Dasar;
use App\Models\PenghasilanLain;
use App\Penggajian\HakKaryawan;
use App\Penggajian\MesinGaji;
use App\Penggajian\Regulasi;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** Tombol khusus di halaman detail modul. Setiap fungsi mengembalikan kalimat hasil. */
class AksiModul
{
    public static function kompensasi(Dasar $x, Request $r): string
    {
        if ($x->jenis !== 'PKWT' || $x->kompensasi_dibayar) {
            throw ValidationException::withMessages(['kontrak' => $x->kompensasi_dibayar ? 'Uang kompensasi kontrak ini sudah dicatat.' : 'Uang kompensasi hanya untuk PKWT.']);
        }
        $k = $x->karyawan;
        $sampai = $x->selesai->isPast() ? $x->selesai : ($k->tanggal_keluar ?? $x->selesai);
        $bulan = HakKaryawan::bulanPenuh($x->mulai, $sampai->copy()->addDay());
        $n = (new HakKaryawan(Regulasi::pada($sampai)))->kompensasiPkwt($k->gaji_pokok, $bulan);
        PenghasilanLain::create(['karyawan_id' => $k->id, 'jenis' => 'tunjangan', 'nama' => 'Uang kompensasi PKWT', 'nominal' => $n, 'kena_pajak' => true, 'tanggal' => today(), 'keterangan' => "{$x->nomor}, {$bulan} bulan"]);
        $x->update(['kompensasi_dibayar' => true]);

        return 'Uang kompensasi '.rp($n)." untuk {$bulan} bulan kerja masuk ke periode gaji berikutnya.";
    }

    public static function terapkan(Dasar $x, Request $r): string
    {
        if ($x->diterapkan) {
            throw ValidationException::withMessages(['karier' => 'Perubahan ini sudah diterapkan.']);
        }
        $lama = $x->karyawan->gaji_pokok;
        TugasHarian::terapkan($x);
        $rapel = $x->gaji_baru ? MesinGaji::buatRapel($x->karyawan->refresh(), $lama, $x->gaji_baru, $x->berlaku) : null;

        return 'Data karyawan sudah diperbarui.'.($rapel ? ' Rapel '.rp($rapel->nominal).' masuk ke gaji berikutnya.' : '');
    }

    public static function tunda_angsuran(Dasar $x, Request $r): string
    {
        $a = Angsuran::where('pinjaman_id', $x->id)->where('status', 'belum')->orderBy('ke')->get();
        if ($x->status !== 'berjalan' || $a->isEmpty()) {
            throw ValidationException::withMessages(['pinjaman' => 'Tidak ada angsuran yang bisa ditunda.']);
        }
        foreach ($a as $i) {
            $i->update(['jatuh_tempo' => $i->jatuh_tempo->copy()->addMonthNoOverflow()]);
        }

        return 'Angsuran berikutnya mundur ke '.tgl($a->first()->jatuh_tempo).'.';
    }

    public static function mulai_penilaian(Dasar $x, Request $r): string
    {
        return PenilaianKinerja::bagikan($x).' formulir penilaian dibagikan.';
    }

    public static function hitung_nilai(Dasar $x, Request $r): string
    {
        return PenilaianKinerja::hitung($x).' nilai akhir dihitung. Lanjutkan ke kalibrasi di menu Hasil penilaian.';
    }
}
