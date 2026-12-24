<?php

namespace App\Layanan;

use App\Dukungan\Lingkup;
use App\Models\Absensi;
use App\Models\HasilKinerja;
use App\Models\JenisCuti;
use App\Models\Karyawan;
use App\Models\Klaim;
use App\Models\Kontrak;
use App\Models\Lembur;
use App\Models\PeriodeGaji;
use App\Models\PesertaPelatihan;
use App\Models\Pinjaman;
use App\Models\RiwayatKarier;
use App\Models\SlipGaji;
use App\Models\User;
use App\Penggajian\HakKaryawan;
use App\Penggajian\MesinGaji;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** Laporan siap pakai. Tiap laporan mengembalikan baris pertama berupa judul kolom. */
class LaporanSiap
{
    /** kunci => [judul, izin, keterangan] */
    public const DAFTAR = [
        'daftar' => ['Daftar karyawan', 'karyawan', 'Semua karyawan aktif beserta jabatan dan masa kerja'],
        'masuk_keluar' => ['Karyawan masuk dan keluar', 'karyawan', 'Jumlah masuk, keluar, dan tingkat keluar per bulan'],
        'kontrak' => ['Kontrak segera habis', 'karyawan', 'PKWT yang berakhir dalam 90 hari'],
        'wlkp' => ['Ringkasan Wajib Lapor Ketenagakerjaan', 'karyawan', 'Jumlah menurut jenis kelamin, status, umur, dan pendidikan'],
        'absensi' => ['Rekap kehadiran', 'kehadiran', 'Hadir, telat, alpa, dan jam kerja per orang'],
        'telat' => ['Peringkat keterlambatan', 'kehadiran', 'Diurutkan dari menit telat terbanyak'],
        'lembur' => ['Lembur per karyawan', 'kehadiran', 'Jam dan upah lembur yang disetujui'],
        'cuti' => ['Saldo cuti dan nilainya', 'cuti', 'Sisa cuti dan perkiraan nilainya bila diuangkan'],
        'gaji_departemen' => ['Biaya gaji per departemen', 'gaji', 'Dari periode gaji yang sudah disetujui'],
        'gaji_komponen' => ['Biaya gaji per komponen', 'gaji', 'Total tiap komponen slip'],
        'pajak' => ['PPh 21 per karyawan', 'gaji', 'Bruto, PPh 21, dan bagian ditanggung pemerintah'],
        'bpjs' => ['Iuran BPJS per karyawan', 'gaji', 'Bagian karyawan dan perusahaan'],
        'umk' => ['Cek upah minimum', 'gaji', 'Karyawan dengan upah di bawah UMK lokasi kerjanya'],
        'skala_upah' => ['Struktur dan skala upah', 'gaji', 'Posisi gaji terhadap rentang grade'],
        'kesetaraan' => ['Kesetaraan upah', 'gaji', 'Rata-rata gaji laki-laki dan perempuan di jabatan yang sama'],
        'klaim' => ['Klaim per jenis', 'keuangan', 'Jumlah klaim yang disetujui'],
        'pinjaman' => ['Sisa pinjaman', 'keuangan', 'Pinjaman yang masih berjalan'],
        'kinerja' => ['Hasil penilaian kinerja', 'kinerja', 'Nilai akhir per siklus'],
        'pelatihan' => ['Riwayat pelatihan', 'pelatihan', 'Peserta, nilai, dan biaya'],
    ];

    public static function buat(string $kunci, User $u, Carbon $dari, Carbon $sampai): array
    {
        abort_unless(isset(self::DAFTAR[$kunci]), 404);
        abort_unless($u->bisa(self::DAFTAR[$kunci][1]) && (self::DAFTAR[$kunci][1] !== 'gaji' || $u->lingkup() === 'semua'), 403);

        return self::{'l_'.$kunci}($u, $dari, $sampai);
    }

    private static function aktif(User $u): Collection
    {
        return Lingkup::karyawan(Karyawan::with('departemen', 'jabatan.grade', 'lokasi', 'perusahaan', 'polaKerja', 'komponenKaryawan')->where('karyawan.status', 'aktif'), $u)->orderBy('nama')->get();
    }

    private static function slip(User $u, Carbon $a, Carbon $b)
    {
        return Lingkup::terapkan(SlipGaji::with('karyawan.departemen', 'slipRincian', 'periodeGaji'), $u)->whereHas('periodeGaji', fn ($q) => $q->where('simulasi', false)->whereIn('status', ['disetujui', 'dibayar'])->whereBetween('tanggal_bayar', [$a->toDateString(), $b->toDateString()]))->get();
    }

    private static function l_daftar(User $u): array
    {
        return [['NIK', 'Nama', 'Departemen', 'Jabatan', 'Lokasi', 'Status kerja', 'Tanggal masuk', 'Masa kerja (bulan)'], ...self::aktif($u)->map(fn ($k) => [$k->nik_karyawan, $k->nama, $k->departemen?->nama, $k->jabatan?->nama, $k->lokasi?->nama, $k->status_kerja, $k->tanggal_masuk->toDateString(), HakKaryawan::bulanPenuh($k->tanggal_masuk, today())])];
    }

    public static function l_masuk_keluar(User $u, Carbon $a, Carbon $b): array
    {
        $semua = Lingkup::karyawan(Karyawan::query(), $u)->get(['id', 'tanggal_masuk', 'tanggal_keluar']);
        $h = [['Bulan', 'Awal bulan', 'Masuk', 'Keluar', 'Akhir bulan', 'Tingkat keluar (%)']];
        for ($m = $a->copy()->startOfMonth(); $m->lte($b); $m->addMonth()) {
            $x = $m->toDateString();
            $y = $m->copy()->endOfMonth()->toDateString();
            $awal = $semua->filter(fn ($k) => $k->tanggal_masuk->toDateString() < $x && (! $k->tanggal_keluar || $k->tanggal_keluar->toDateString() >= $x))->count();
            $masuk = $semua->filter(fn ($k) => $k->tanggal_masuk->toDateString() >= $x && $k->tanggal_masuk->toDateString() <= $y)->count();
            $keluar = $semua->filter(fn ($k) => $k->tanggal_keluar && $k->tanggal_keluar->toDateString() >= $x && $k->tanggal_keluar->toDateString() <= $y)->count();
            $akhir = $awal + $masuk - $keluar;
            $h[] = [tgl($m, 'MMM YYYY'), $awal, $masuk, $keluar, $akhir, round($keluar / max(1, ($awal + $akhir) / 2) * 100, 1)];
        }

        return $h;
    }

    private static function l_kontrak(User $u): array
    {
        return [['NIK', 'Nama', 'Nomor kontrak', 'Mulai', 'Berakhir', 'Sisa hari', 'Perpanjangan ke'], ...Lingkup::terapkan(Kontrak::with('karyawan'), $u)->where('status', 'aktif')->whereBetween('selesai', [today()->toDateString(), today()->addDays(90)->toDateString()])->orderBy('selesai')->get()->map(fn ($k) => [$k->karyawan->nik_karyawan, $k->karyawan->nama, $k->nomor, $k->mulai->toDateString(), $k->selesai->toDateString(), (int) today()->diffInDays($k->selesai), $k->perpanjangan_ke])];
    }

    private static function l_wlkp(User $u): array
    {
        $a = self::aktif($u)->load('pendidikan');
        $h = [['Kelompok', 'Rincian', 'Laki-laki', 'Perempuan', 'Belum diisi', 'Jumlah']];
        $umur = fn ($k) => ! $k->tanggal_lahir ? 'Belum diisi' : match (true) {
            ($n = $k->tanggal_lahir->age) < 18 => 'Di bawah 18', $n <= 24 => '18 sampai 24', $n <= 34 => '25 sampai 34', $n <= 44 => '35 sampai 44', $n <= 54 => '45 sampai 54', default => '55 ke atas'
        };
        foreach (['Status kerja' => fn ($k) => $k->status_kerja, 'Umur' => $umur, 'Pendidikan' => fn ($k) => $k->pendidikan->sortByDesc('tahun_lulus')->first()?->jenjang ?? 'Belum diisi', 'Kewarganegaraan' => fn ($k) => $k->kewarganegaraan ?: 'Belum diisi', 'Lokasi' => fn ($k) => $k->lokasi?->nama ?? 'Belum diisi'] as $n => $f) {
            foreach ($a->groupBy($f)->sortKeys() as $r => $g) {
                $l = $g->where('jenis_kelamin', 'L')->count();
                $p = $g->where('jenis_kelamin', 'P')->count();
                $h[] = [$n, $r, $l, $p, $g->count() - $l - $p, $g->count()];
            }
        }

        return $h;
    }

    private static function l_absensi(User $u, Carbon $a, Carbon $b): array
    {
        return [['NIK', 'Nama', 'Departemen', 'Hari kerja', 'Hadir', 'Telat (kali)', 'Telat (menit)', 'Cuti', 'Tidak masuk', 'Jam kerja', 'Kehadiran (%)'], ...self::aktif($u)->map(function ($k) use ($a, $b) {
            $r = Kehadiran::rekap($k, $a, $b->copy()->min(today()));

            return [$k->nik_karyawan, $k->nama, $k->departemen?->nama, $r['hari_aktif'], $r['hadir'], $r['telat_kali'], $r['telat_menit'], $r['cuti'], $r['alpa'], round($r['kerja_menit'] / 60, 1), $r['hadir'] + $r['alpa'] > 0 ? round($r['hadir'] / ($r['hadir'] + $r['alpa']) * 100, 1) : null];
        })];
    }

    private static function l_telat(User $u, Carbon $a, Carbon $b): array
    {
        return [['NIK', 'Nama', 'Kali telat', 'Total menit', 'Rata-rata menit'], ...Lingkup::terapkan(Absensi::with('karyawan'), $u)->where('telat_menit', '>', 0)->whereBetween('tanggal', [$a->toDateString(), $b->toDateString()])->get()->groupBy('karyawan_id')->map(fn ($g) => [$g[0]->karyawan->nik_karyawan, $g[0]->karyawan->nama, $g->count(), $g->sum('telat_menit'), round($g->avg('telat_menit'))])->sortByDesc(3)->values()];
    }

    private static function l_lembur(User $u, Carbon $a, Carbon $b): array
    {
        $g = $u->bisa('gaji');

        return [['NIK', 'Nama', 'Pengajuan', 'Jam', ...($g ? ['Upah'] : [])], ...Lingkup::terapkan(Lembur::with('karyawan'), $u)->where('status', 'disetujui')->whereBetween('tanggal', [$a->toDateString(), $b->toDateString()])->get()->groupBy('karyawan_id')->map(fn ($x) => [$x[0]->karyawan->nik_karyawan, $x[0]->karyawan->nama, $x->count(), (float) $x->sum('jam'), ...($g ? [(int) $x->sum('upah')] : [])])->sortByDesc(3)->values()];
    }

    private static function l_cuti(User $u): array
    {
        $j = JenisCuti::where('kode', 'TAHUNAN')->first() ?? JenisCuti::where('potong_saldo', true)->first();
        $g = $u->bisa('gaji');

        return [['NIK', 'Nama', 'Hak', 'Terpakai', 'Menunggu', 'Sisa', ...($g ? ['Perkiraan nilai'] : [])], ...($j ? self::aktif($u)->map(function ($k) use ($j, $g) {
            $s = PengelolaCuti::saldo($k, $j);

            return [$k->nik_karyawan, $k->nama, $s['hak'], $s['terpakai'], $s['menunggu'], $s['sisa'], ...($g ? [(int) round(max(0, $s['sisa']) * ($k->upah_harian ?: $k->gaji_pokok / ($k->perusahaan->pola_hari >= 6 ? 25 : 21)))] : [])];
        }) : [])];
    }

    private static function l_gaji_departemen(User $u, Carbon $a, Carbon $b): array
    {
        return [['Departemen', 'Orang', 'Pendapatan', 'Potongan', 'PPh 21', 'Gaji bersih', 'Biaya perusahaan'], ...self::slip($u, $a, $b)->groupBy(fn ($s) => $s->karyawan->departemen?->nama ?? 'Tanpa departemen')->map(fn ($g, $n) => [$n, $g->unique('karyawan_id')->count(), $g->sum('pendapatan'), $g->sum('potongan'), $g->sum('pph'), $g->sum('bersih'), $g->sum('biaya_perusahaan')])->sortKeys()->values()];
    }

    private static function l_gaji_komponen(User $u, Carbon $a, Carbon $b): array
    {
        return [['Komponen', 'Jenis', 'Orang', 'Total'], ...self::slip($u, $a, $b)->flatMap->slipRincian->groupBy(fn ($r) => $r->jenis.'|'.$r->kode)->map(fn ($g) => [$g[0]->nama, $g[0]->jenis, $g->unique('slip_gaji_id')->count(), $g->sum('nominal')])->sortBy(fn ($x) => $x[1].$x[0])->values()];
    }

    private static function l_pajak(User $u, Carbon $a, Carbon $b): array
    {
        return [['NIK', 'Nama', 'PTKP', 'Bruto', 'PPh 21', 'Ditanggung pemerintah'], ...self::slip($u, $a, $b)->groupBy('karyawan_id')->map(fn ($g) => [$g[0]->karyawan->nik_karyawan, $g[0]->karyawan->nama, $g->last()->status_ptkp, $g->sum('bruto_pajak'), $g->sum('pph'), $g->sum('pph_dtp')])->sortBy(1)->values()];
    }

    private static function l_bpjs(User $u, Carbon $a, Carbon $b): array
    {
        return [['NIK', 'Nama', 'Dibayar karyawan', 'Dibayar perusahaan'], ...self::slip($u, $a, $b)->groupBy('karyawan_id')->map(function ($g) {
            $r = $g->flatMap->slipRincian->filter(fn ($r) => str_starts_with($r->kode, 'BPJS'));

            return [$g[0]->karyawan->nik_karyawan, $g[0]->karyawan->nama, $r->where('jenis', 'potongan')->sum('nominal'), $r->where('jenis', 'perusahaan')->sum('nominal')];
        })->sortBy(1)->values()];
    }

    private static function l_umk(User $u): array
    {
        $h = [['NIK', 'Nama', 'Lokasi', 'Pokok dan tunjangan tetap', 'Upah minimum', 'Kurang']];
        foreach (self::aktif($u)->where('jenis_upah', 'bulanan')->groupBy('perusahaan_id') as $g) {
            $m = new MesinGaji(new PeriodeGaji(['perusahaan_id' => $g[0]->perusahaan_id, 'mulai' => today()->startOfMonth(), 'selesai' => today()->endOfMonth(), 'tanggal_bayar' => today(), 'tahun' => today()->year, 'bulan' => today()->month, 'jenis' => 'gaji']));
            foreach ($g as $k) {
                $d = $m->dasar($k);
                $min = $m->upahMinimum($k);
                $upah = $d['pokok'] + $d['tetap'];
                if ($min && $upah < $min) {
                    $h[] = [$k->nik_karyawan, $k->nama, $k->lokasi?->nama, $upah, $min, $min - $upah];
                }
            }
        }

        return $h;
    }

    private static function l_skala_upah(User $u): array
    {
        return [['NIK', 'Nama', 'Jabatan', 'Grade', 'Gaji pokok', 'Batas bawah', 'Titik tengah', 'Batas atas', 'Posisi terhadap titik tengah (%)', 'Keterangan'], ...self::aktif($u)->filter(fn ($k) => $k->jabatan?->grade)->map(function ($k) {
            $g = $k->jabatan->grade;

            return [$k->nik_karyawan, $k->nama, $k->jabatan->nama, $g->nama, $k->gaji_pokok, $g->upah_min, $g->upah_tengah, $g->upah_maks, $g->upah_tengah ? round($k->gaji_pokok / $g->upah_tengah * 100, 1) : null, $k->gaji_pokok < $g->upah_min ? 'Di bawah rentang' : ($g->upah_maks && $k->gaji_pokok > $g->upah_maks ? 'Di atas rentang' : 'Dalam rentang')];
        })->values()];
    }

    private static function l_kesetaraan(User $u): array
    {
        // Kelompok kecil tidak ditampilkan supaya gaji seseorang tidak bisa ditebak.
        return [['Jabatan', 'Laki-laki', 'Perempuan', 'Rata-rata laki-laki', 'Rata-rata perempuan', 'Selisih (%)'], ...self::aktif($u)->where('gaji_pokok', '>', 0)->groupBy(fn ($k) => $k->jabatan?->nama ?? 'Tanpa jabatan')->map(function ($g, $n) {
            [$l, $p] = [$g->where('jenis_kelamin', 'L'), $g->where('jenis_kelamin', 'P')];

            return $l->count() < 2 || $p->count() < 2 ? null : [$n, $l->count(), $p->count(), (int) $l->avg('gaji_pokok'), (int) $p->avg('gaji_pokok'), round(($p->avg('gaji_pokok') / $l->avg('gaji_pokok') - 1) * 100, 1)];
        })->filter()->values()];
    }

    private static function l_klaim(User $u, Carbon $a, Carbon $b): array
    {
        return [['Jenis klaim', 'Jumlah klaim', 'Total disetujui'], ...Lingkup::terapkan(Klaim::with('jenisKlaim'), $u)->whereIn('status', ['disetujui', 'dibayar'])->whereBetween('tanggal', [$a->toDateString(), $b->toDateString()])->get()->groupBy(fn ($k) => $k->jenisKlaim?->nama)->map(fn ($g, $n) => [$n, $g->count(), $g->sum('disetujui')])->values()];
    }

    private static function l_pinjaman(User $u): array
    {
        return [['NIK', 'Nama', 'Jenis', 'Pinjaman', 'Angsuran', 'Sisa'], ...Lingkup::terapkan(Pinjaman::with('karyawan'), $u)->where('status', 'berjalan')->get()->map(fn ($p) => [$p->karyawan->nik_karyawan, $p->karyawan->nama, $p->jenis, $p->jumlah, $p->angsuran, $p->sisa])];
    }

    private static function l_kinerja(User $u, Carbon $a, Carbon $b): array
    {
        return [['Siklus', 'NIK', 'Nama', 'KPI', 'Kompetensi', 'Perilaku', 'Nilai akhir', 'Setelah kalibrasi', 'Predikat'], ...Lingkup::terapkan(HasilKinerja::with('karyawan', 'siklusKinerja'), $u)->whereHas('siklusKinerja', fn ($q) => $q->where('selesai', '>=', $a->toDateString())->where('mulai', '<=', $b->toDateString()))->get()->map(fn ($h) => [$h->siklusKinerja->nama, $h->karyawan->nik_karyawan, $h->karyawan->nama, $h->nilai_kpi, $h->nilai_kompetensi, $h->nilai_perilaku, $h->nilai_akhir, $h->nilai_kalibrasi, $h->predikat])];
    }

    private static function l_pelatihan(User $u, Carbon $a, Carbon $b): array
    {
        return [['Pelatihan', 'Mulai', 'NIK', 'Nama', 'Status', 'Nilai awal', 'Nilai akhir'], ...Lingkup::terapkan(PesertaPelatihan::with('karyawan', 'pelatihan'), $u)->whereHas('pelatihan', fn ($q) => $q->whereBetween('mulai', [$a->toDateString(), $b->toDateString()]))->get()->map(fn ($p) => [$p->pelatihan->nama, $p->pelatihan->mulai->toDateString(), $p->karyawan->nik_karyawan, $p->karyawan->nama, $p->status, $p->nilai_awal, $p->nilai_akhir])];
    }

    /**
     * Tanda risiko keluar, dengan alasannya. Hitungan sederhana dan terbuka, bukan ramalan.
     *
     * @return array<int,array{0:Karyawan,1:int,2:array<string>}>
     */
    public static function risikoKeluar(User $u): array
    {
        $h = [];
        $naik = RiwayatKarier::whereIn('jenis', ['kenaikan_gaji', 'promosi'])->selectRaw('karyawan_id, max(berlaku) as t')->groupBy('karyawan_id')->pluck('t', 'karyawan_id');
        $telat = Absensi::where('tanggal', '>=', today()->subDays(60)->toDateString())->where('telat_menit', '>', 0)->selectRaw('karyawan_id, sum(case when tanggal >= ? then 1 else 0 end) as baru, sum(case when tanggal < ? then 1 else 0 end) as lama', [today()->subDays(30)->toDateString(), today()->subDays(30)->toDateString()])->groupBy('karyawan_id')->get()->keyBy('karyawan_id');
        $nilai = HasilKinerja::latest('id')->get()->unique('karyawan_id')->keyBy('karyawan_id');
        foreach (self::aktif($u) as $k) {
            $a = [];
            $bulan = HakKaryawan::bulanPenuh($k->tanggal_masuk, today());
            $skor = 0;
            if ($bulan >= 18 && (! isset($naik[$k->id]) || Carbon::parse($naik[$k->id])->lt(today()->subMonths(18)))) {
                $skor += 30;
                $a[] = 'Belum ada kenaikan gaji atau promosi 18 bulan terakhir';
            }
            if ($k->status_kerja === 'PKWT' && ($c = $k->kontrak()->where('status', 'aktif')->whereBetween('selesai', [today()->toDateString(), today()->addDays(90)->toDateString()])->first())) {
                $skor += 25;
                $a[] = 'Kontrak berakhir '.tgl($c->selesai);
            }
            if (($t = $telat[$k->id] ?? null) && $t->baru >= 3 && $t->baru > $t->lama * 1.5) {
                $skor += 20;
                $a[] = "Telat {$t->baru} kali dalam 30 hari, naik dari {$t->lama}";
            }
            if ($u->bisa('gaji') && ($g = $k->jabatan?->grade) && $g->upah_tengah && $k->gaji_pokok < $g->upah_tengah * .85) {
                $skor += 15;
                $a[] = 'Gaji jauh di bawah titik tengah grade';
            }
            if ($skor && in_array($nilai[$k->id]->predikat ?? '', ['Istimewa', 'Sangat baik'], true)) {
                $skor += 10;
                $a[] = 'Kinerjanya tinggi, jadi banyak dicari';
            }
            if ($skor >= 40) {
                $h[] = [$k, min(100, $skor), $a];
            }
        }
        usort($h, fn ($x, $y) => $y[1] <=> $x[1]);

        return array_slice($h, 0, 15);
    }
}
