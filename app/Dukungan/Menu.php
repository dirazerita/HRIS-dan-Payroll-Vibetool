<?php

namespace App\Dukungan;

use App\Layanan\AlurPengajuan;
use App\Models\Karyawan;
use App\Models\User;
use App\Modul\Kolom;
use App\Modul\Modul;
use Illuminate\Support\Facades\Schema;

class Menu
{
    private static array $pilihan = [];

    private static ?int $tunggu = null;

    /** @return array<string,array{ikon:string,isi:array}> */
    public static function untuk(User $u): array
    {
        $m = fn (string ...$k) => array_values(array_filter(array_map(fn ($x) => $u->bisa(Modul::semua()[$x]['izin']) ? ["/m/$x", Modul::semua()[$x]['judul']] : null, $k)));
        $h = fn (string $izin, string $url, string $nama) => $u->bisa($izin) ? [[$url, $nama]] : [];
        $s = $u->lingkup() === 'semua';
        $semua = [
            'Karyawan' => ['orang', [...$h('karyawan', '/karyawan', 'Data karyawan'), ...$h('karyawan', '/bagan', 'Bagan organisasi'), ...$m('kontrak', 'riwayat_karier', 'dokumen_karyawan', 'surat_peringatan'), ...$h('karyawan', '/surat', 'Surat'), ...$h('karyawan', '/orientasi', 'Orientasi dan serah terima'), ...($s && $u->bisa('karyawan', 'kelola') ? $h('gaji', '/phk', 'Karyawan keluar dan pesangon') : []), ...$m('pengunduran_diri', 'wawancara_keluar', 'perubahan_data', 'delegasi')]],
            'Kehadiran' => ['jam', [...$h('kehadiran', '/kehadiran', 'Kehadiran harian'), ...$h('kehadiran', '/jadwal', 'Jadwal shift'), ...$h('kehadiran', '/kehadiran/rekap', 'Rekap kehadiran'), ...$h('kehadiran', '/kehadiran/peta', 'Peta lapangan'), ...$m('koreksi_absen', 'lembur', 'tukar_shift', 'shift_terbuka', 'lembar_waktu', 'kunjungan'), ...($s ? $m('shift', 'pola_kerja', 'hari_libur', 'mesin_absen') : [])]],
            'Cuti' => ['kalender', [...$m('cuti'), ...$h('cuti', '/kalender', 'Kalender cuti tim'), ...$h('cuti', '/cuti/saldo', 'Saldo cuti'), ...($s ? $m('jenis_cuti', 'mutasi_cuti', 'tanggal_blokir_cuti') : [])]],
            'Gaji' => ['uang', $s ? [...$h('gaji', '/gaji', 'Penggajian'), ...$m('penghasilan_lain', 'hasil_borongan', 'natura'), ...$h('gaji', '/pajak', 'Pajak dan bukti potong'), ...$h('gaji', '/merit', 'Kenaikan gaji'), ...$h('gaji', '/kalkulator', 'Kalkulator'), ...$m('komponen_gaji', 'komponen_karyawan', 'kelompok_gaji', 'grade', 'saldo_pajak_awal'), ...$h('gaji', '/aturan', 'Aturan dan tarif')] : []],
            'Keuangan' => ['dompet', $m('klaim', 'pinjaman', 'perjalanan_dinas', 'gaji_di_muka', 'jenis_klaim', 'kas_kecil')],
            'Rekrutmen' => ['tas', [...$h('rekrutmen', '/rekrutmen', 'Papan pelamar'), ...$m('lowongan', 'permintaan_tk', 'pelamar', 'tes')]],
            'Kinerja' => ['target', [...$h('kinerja', '/kinerja', 'Hasil penilaian'), ...$m('siklus_kinerja', 'kpi', 'tujuan', 'hasil_kunci'), ...($s ? $h('kinerja', '/talenta', 'Peta talenta 9 kotak') : []), ...$h('kinerja', '/keahlian', 'Matriks keahlian'), ...$m('kompetensi', 'kompetensi_jabatan', 'kompetensi_karyawan', 'obrolan_11', 'pengembangan', 'suksesi')]],
            'Pelatihan' => ['buku', $m('pelatihan', 'peserta_pelatihan', 'kursus', 'materi', 'sertifikat')],
            'Komunikasi' => ['bicara', [...$m('pengumuman', 'survei'), ...$h('keterlibatan', '/tiket', 'Tiket HR'), ...$h('pelanggaran', '/pelanggaran', 'Laporan pelanggaran'), ...$m('artikel', 'hadiah', 'tukar_hadiah')]],
            'Operasional' => ['kotak', [...$h('operasional', '/papan-tugas', 'Papan tugas'), ...$m('proyek', 'tugas', 'aset', 'serah_aset', 'ruang', 'pesan_ruang', 'tamu', 'kendaraan', 'insiden_k3', 'formulir', 'isian_formulir')]],
            'Laporan' => ['grafik', [...$h('laporan', '/analitik', 'Analitik SDM'), ...$h('laporan', '/laporan', 'Laporan siap pakai'), ...$h('laporan', '/laporan/kustom', 'Pembuat laporan')]],
            'Perusahaan' => ['gedung', $s ? $m('perusahaan', 'lokasi', 'departemen', 'jabatan', 'posisi', 'pusat_biaya') : []],
            'Pengaturan' => ['atur', $s ? [...$h('pengaturan', '/pengaturan', 'Pengaturan umum'), ...$h('pengaturan', '/pengguna', 'Pengguna'), ...$h('pengaturan', '/peran', 'Peran dan izin'), ...$m('alur_persetujuan', 'otomasi', 'templat_surat', 'daftar_tugas_templat', 'kolom_kustom', 'webhook'), ...$h('pengaturan', '/token', 'Kunci API'), ...$h('audit', '/audit', 'Log audit')] : []],
        ];

        return array_map(fn ($x) => ['ikon' => $x[0], 'isi' => $x[1]], array_filter($semua, fn ($x) => $x[1] !== []));
    }

    public static function jumlahTunggu(User $u): int
    {
        return self::$tunggu ??= AlurPengajuan::untuk($u)->count();
    }

    /** Isi pilihan untuk kolom relasi, mengikuti batas data pengguna. */
    public static function pilihanRelasi(Kolom $k, mixed $kini = null): array
    {
        $kelas = $k->kelasRelasi();
        $label = $k->kolomLabel();
        $u = auth()->user();
        $kunci = $kelas.$label;
        if (! isset(self::$pilihan[$kunci])) {
            $q = $kelas::query();
            $kolom = Schema::getColumnListing((new $kelas)->getTable());
            if ($kelas === Karyawan::class) {
                // Rekan kerja boleh dipilih sebagai pengganti atau teman tukar shift.
                $q->where('status', 'aktif')->when($u?->karyawan && $u->lingkup() !== 'semua', fn ($w) => $w->where('perusahaan_id', $u->karyawan->perusahaan_id));
                if ($u && $u->lingkup() === 'semua') {
                    Lingkup::karyawan($q, $u);
                }
            } elseif ($u) {
                Lingkup::terapkan($q, $u);
                if (in_array('aktif', $kolom, true)) {
                    $q->where('aktif', true);
                }
            }
            self::$pilihan[$kunci] = $q->orderBy($label)->limit(2000)->get($kelas === Karyawan::class ? ['id', 'nama', 'nik_karyawan'] : ['id', $label])
                ->mapWithKeys(fn ($x) => [$x->id => $kelas === Karyawan::class ? "{$x->nama} ({$x->nik_karyawan})" : mb_substr((string) $x->$label, 0, 80)])->all();
        }
        $p = self::$pilihan[$kunci];
        if ($kini && ! isset($p[$kini]) && $x = $kelas::find($kini)) {
            $p[$kini] = $x->$label;
        }

        return $p;
    }

    public static function segarkan(): void
    {
        self::$pilihan = [];
        self::$tunggu = null;
    }
}
