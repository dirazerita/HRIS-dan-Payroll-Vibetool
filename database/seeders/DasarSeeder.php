<?php

namespace Database\Seeders;

use App\Models\AlurPersetujuan;
use App\Models\DaftarTugasTemplat;
use App\Models\HariLibur;
use App\Models\JenisCuti;
use App\Models\JenisKlaim;
use App\Models\Kompetensi;
use App\Models\KomponenGaji;
use App\Models\Peran;
use App\Models\PolaKerja;
use App\Models\Regulasi;
use App\Models\Shift;
use App\Models\TemplatSurat;
use Illuminate\Database\Seeder;

/** Isi awal yang dibutuhkan semua pemakai. Aman dijalankan ulang: yang sudah ada tidak ditimpa. */
class DasarSeeder extends Seeder
{
    public function run(): void
    {
        $this->peran();
        $this->regulasi();
        $this->libur();
        $this->kehadiran();
        $this->cuti();
        $this->gaji();
        $this->alur();
        $this->surat();
        $this->orientasi();
        foreach (['Komunikasi' => 'inti', 'Kerja sama' => 'inti', 'Orientasi hasil' => 'inti', 'Pelayanan' => 'inti', 'Mengolah data' => 'teknis', 'Mengelola proyek' => 'teknis', 'Memimpin tim' => 'kepemimpinan', 'Mengambil keputusan' => 'kepemimpinan'] as $n => $g) {
            Kompetensi::firstOrCreate(['nama' => $n], ['kelompok' => $g]);
        }
    }

    private function peran(): void
    {
        $kelola = fn (array $k) => array_fill_keys($k, 'kelola');
        foreach ([
            ['Pemilik', 'semua', ['*' => 'kelola'], 'Semua akses'],
            ['HR', 'semua', $kelola(['karyawan', 'organisasi', 'kehadiran', 'cuti', 'gaji', 'keuangan', 'rekrutmen', 'kinerja', 'pelatihan', 'keterlibatan', 'operasional', 'laporan', 'pengaturan']) + ['audit' => 'lihat'], 'Mengelola karyawan dan menghitung gaji, tetapi tidak menyetujuinya'],
            ['Keuangan', 'semua', ['gaji' => 'lihat', 'gaji_setujui' => 'kelola', 'keuangan' => 'kelola', 'laporan' => 'lihat', 'karyawan' => 'lihat'], 'Menyetujui dan mencatat pembayaran gaji'],
            ['Atasan', 'tim', ['karyawan' => 'lihat', 'kehadiran' => 'kelola', 'cuti' => 'lihat', 'kinerja' => 'kelola', 'operasional' => 'kelola', 'laporan' => 'lihat'], 'Hanya melihat bawahannya'],
            ['Kepatuhan', 'semua', ['pelanggaran' => 'kelola', 'audit' => 'lihat'], 'Menangani laporan pelanggaran'],
            ['Karyawan', 'sendiri', [], 'Hanya halaman karyawan'],
        ] as [$n, $l, $i, $k]) {
            Peran::firstOrCreate(['nama' => $n], ['lingkup' => $l, 'izin' => $i, 'keterangan' => $k, 'bawaan' => true]);
        }
    }

    private function regulasi(): void
    {
        foreach (require database_path('data/regulasi.php') as $r) {
            Regulasi::firstOrCreate(['kode' => $r['kode'], 'berlaku' => $r['berlaku']], ['nama' => $r['nama'], 'sampai' => $r['sampai'] ?? null, 'sumber' => $r['sumber'], 'nilai' => $r['nilai']]);
        }
        \App\Penggajian\Regulasi::segarkan();
    }

    /** SKB libur nasional dan cuti bersama 2026 dan 2027. */
    private function libur(): void
    {
        $nasional = [
            '2026-01-01' => 'Tahun Baru', '2026-01-16' => 'Isra Mikraj', '2026-02-17' => 'Tahun Baru Imlek', '2026-03-19' => 'Hari Suci Nyepi', '2026-03-21' => 'Idulfitri 1447 H', '2026-03-22' => 'Idulfitri 1447 H', '2026-04-03' => 'Wafat Yesus Kristus', '2026-04-05' => 'Kebangkitan Yesus Kristus', '2026-05-01' => 'Hari Buruh', '2026-05-14' => 'Kenaikan Yesus Kristus', '2026-05-27' => 'Iduladha 1447 H', '2026-05-31' => 'Hari Raya Waisak', '2026-06-01' => 'Hari Lahir Pancasila', '2026-06-16' => 'Tahun Baru Islam 1448 H', '2026-08-17' => 'Hari Kemerdekaan', '2026-08-25' => 'Maulid Nabi Muhammad', '2026-12-25' => 'Hari Raya Natal',
            '2027-01-01' => 'Tahun Baru', '2027-01-05' => 'Isra Mikraj', '2027-02-06' => 'Tahun Baru Imlek', '2027-03-08' => 'Hari Suci Nyepi', '2027-03-10' => 'Idulfitri 1448 H', '2027-03-11' => 'Idulfitri 1448 H', '2027-03-26' => 'Wafat Yesus Kristus', '2027-03-28' => 'Kebangkitan Yesus Kristus', '2027-05-01' => 'Hari Buruh', '2027-05-06' => 'Kenaikan Yesus Kristus', '2027-05-17' => 'Iduladha 1448 H', '2027-05-20' => 'Hari Raya Waisak', '2027-06-01' => 'Hari Lahir Pancasila', '2027-06-06' => 'Tahun Baru Islam 1449 H', '2027-08-15' => 'Maulid Nabi Muhammad', '2027-08-17' => 'Hari Kemerdekaan', '2027-12-25' => 'Hari Raya Natal', '2027-12-26' => 'Isra Mikraj',
        ];
        $bersama = ['2026-02-16' => 'Imlek', '2026-03-18' => 'Nyepi', '2026-03-20' => 'Idulfitri', '2026-03-23' => 'Idulfitri', '2026-03-24' => 'Idulfitri', '2026-05-15' => 'Kenaikan Yesus Kristus', '2026-05-28' => 'Iduladha', '2026-12-24' => 'Natal',
            '2027-02-05' => 'Imlek', '2027-03-09' => 'Idulfitri', '2027-03-12' => 'Idulfitri', '2027-03-15' => 'Idulfitri', '2027-03-25' => 'Wafat Yesus Kristus', '2027-05-18' => 'Iduladha', '2027-05-19' => 'Waisak', '2027-12-24' => 'Natal'];
        foreach ($nasional as $t => $n) {
            HariLibur::firstOrCreate(['tanggal' => $t, 'jenis' => 'nasional'], ['nama' => $n]);
        }
        foreach ($bersama as $t => $n) {
            HariLibur::firstOrCreate(['tanggal' => $t, 'jenis' => 'cuti_bersama'], ['nama' => "Cuti bersama {$n}"]);
        }
    }

    private function kehadiran(): void
    {
        if (Shift::exists()) {
            return;
        }
        $kantor = Shift::create(['nama' => 'Kantor', 'kode' => 'K', 'masuk' => '08:00', 'pulang' => '17:00', 'istirahat_menit' => 60, 'toleransi_menit' => 10, 'warna' => '#0F6B4F']);
        $pagi = Shift::create(['nama' => 'Pagi', 'kode' => 'P', 'masuk' => '07:00', 'pulang' => '15:00', 'istirahat_menit' => 60, 'toleransi_menit' => 5, 'warna' => '#B7791F']);
        Shift::create(['nama' => 'Siang', 'kode' => 'S', 'masuk' => '15:00', 'pulang' => '23:00', 'istirahat_menit' => 60, 'toleransi_menit' => 5, 'warna' => '#2B6CB0']);
        Shift::create(['nama' => 'Malam', 'kode' => 'M', 'masuk' => '23:00', 'pulang' => '07:00', 'istirahat_menit' => 60, 'toleransi_menit' => 5, 'lintas_hari' => true, 'tunjangan' => 35000, 'warna' => '#4A3A8A']);
        $minggu = fn (int $s, int $n) => collect(range(1, 7))->mapWithKeys(fn ($h) => [$h => $h <= $n ? $s : null])->all();
        PolaKerja::create(['nama' => 'Kantor 5 hari', 'hari' => $minggu($kantor->id, 5), 'keterangan' => 'Senin sampai Jumat']);
        PolaKerja::create(['nama' => 'Kantor 5 hari, jam fleksibel', 'hari' => $minggu($kantor->id, 5), 'fleksibel' => true, 'keterangan' => 'Tidak dihitung telat']);
        PolaKerja::create(['nama' => 'Produksi 6 hari', 'hari' => $minggu($pagi->id, 6), 'keterangan' => 'Senin sampai Sabtu']);
    }

    private function cuti(): void
    {
        $uu = 'UU 27/2026';
        foreach ([
            ['TAHUNAN', 'Cuti tahunan', ['potong_saldo' => true, 'jatah' => 12, 'min_bulan_kerja' => 12, 'maks_bawa' => 6, 'hangus_bulan' => 6, 'bisa_diuangkan' => true, 'dasar_hukum' => "$uu Pasal 118"]],
            ['SAKIT', 'Sakit', ['perlu_lampiran' => true, 'dasar_hukum' => "$uu Pasal 149, 4 bulan pertama 100%"]],
            ['MELAHIRKAN', 'Cuti melahirkan', ['hitung_kalender' => true, 'maks_hari' => 184, 'jenis_kelamin' => 'P', 'perlu_lampiran' => true, 'dasar_hukum' => "$uu Pasal 121 dan 123, 3 bulan dan bisa ditambah 3 bulan"]],
            ['KEGUGURAN', 'Istirahat keguguran', ['hitung_kalender' => true, 'maks_hari' => 46, 'jenis_kelamin' => 'P', 'perlu_lampiran' => true, 'dasar_hukum' => "$uu Pasal 122"]],
            ['HAID', 'Istirahat haid', ['maks_hari' => 2, 'jenis_kelamin' => 'P', 'dasar_hukum' => "$uu Pasal 120"]],
            ['DAMPING', 'Mendampingi istri melahirkan atau keguguran', ['maks_hari' => 5, 'jenis_kelamin' => 'L', 'dasar_hukum' => "$uu Pasal 124, 2 hari dan bisa ditambah 3 hari"]],
            ['MENIKAH', 'Menikah', ['maks_hari' => 3, 'dasar_hukum' => "$uu Pasal 149"]],
            ['NIKAH_ANAK', 'Menikahkan, mengkhitankan, atau membaptis anak', ['maks_hari' => 2, 'dasar_hukum' => "$uu Pasal 149"]],
            ['DUKA', 'Keluarga inti meninggal', ['maks_hari' => 2, 'dasar_hukum' => "$uu Pasal 149"]],
            ['DUKA_SERUMAH', 'Anggota serumah meninggal', ['maks_hari' => 1, 'dasar_hukum' => "$uu Pasal 149"]],
            ['IBADAH', 'Ibadah haji pertama', ['hitung_kalender' => true, 'maks_hari' => 50, 'min_bulan_kerja' => 12, 'dasar_hukum' => 'Menjalankan ibadah yang diperintahkan agama']],
            ['ISTIRAHAT_PANJANG', 'Istirahat panjang', ['hitung_kalender' => true, 'maks_hari' => 30, 'min_bulan_kerja' => 60, 'dasar_hukum' => "$uu Pasal 118, setelah 5 tahun"]],
            ['PENGGANTI', 'Libur pengganti lembur', ['potong_saldo' => true, 'jatah' => 0]],
            ['TANPA_UPAH', 'Izin tanpa dibayar', ['berbayar' => false, 'persen_upah' => 0]],
        ] as [$k, $n, $x]) {
            JenisCuti::firstOrCreate(['kode' => $k], ['nama' => $n, ...$x]);
        }
    }

    private function gaji(): void
    {
        foreach ([
            ['TUNJ_JABATAN', 'Tunjangan jabatan', ['dasar_bpjs' => true, 'dasar_thr' => true, 'urutan' => 10]],
            ['TUNJ_KOMUNIKASI', 'Tunjangan komunikasi', ['dasar_bpjs' => true, 'dasar_thr' => true, 'urutan' => 20]],
            ['TUNJ_MAKAN', 'Uang makan', ['sifat' => 'tidak_tetap', 'cara' => 'per_hadir', 'nominal' => 25000, 'prorata' => false, 'urutan' => 30]],
            ['TUNJ_TRANSPOR', 'Uang transpor', ['sifat' => 'tidak_tetap', 'cara' => 'per_hadir', 'nominal' => 20000, 'prorata' => false, 'urutan' => 40]],
            ['PREMI_HADIR', 'Premi hadir penuh', ['sifat' => 'tidak_tetap', 'cara' => 'rumus', 'nominal' => 200000, 'rumus' => 'jika(alpa + telat_kali = 0, nominal, 0)', 'prorata' => false, 'urutan' => 50]],
            ['ZAKAT', 'Zakat lewat perusahaan', ['jenis' => 'potongan', 'cara' => 'persen_pokok', 'nominal' => 250, 'kena_pajak' => false, 'prorata' => false, 'urutan' => 80]],
            ['KOPERASI', 'Iuran koperasi', ['jenis' => 'potongan', 'nominal' => 50000, 'kena_pajak' => false, 'prorata' => false, 'urutan' => 90]],
            ['SERIKAT', 'Iuran serikat pekerja', ['jenis' => 'potongan', 'nominal' => 10000, 'kena_pajak' => false, 'prorata' => false, 'urutan' => 91]],
        ] as [$k, $n, $x]) {
            KomponenGaji::firstOrCreate(['kode' => $k], ['nama' => $n, ...$x]);
        }
        foreach ([['Transportasi', 'biaya', 1_000_000, 0], ['Makan dengan klien', 'biaya', 1_500_000, 0], ['Rawat jalan', 'kesehatan', 750_000, 6_000_000], ['Kacamata', 'kesehatan', 1_000_000, 1_000_000], ['Olahraga', 'benefit', 300_000, 3_000_000], ['Internet di rumah', 'benefit', 350_000, 4_200_000]] as [$n, $g, $s, $t]) {
            JenisKlaim::firstOrCreate(['nama' => $n], ['kelompok' => $g, 'plafon_sekali' => $s, 'plafon_tahun' => $t]);
        }
    }

    private function alur(): void
    {
        $a = ['penyetuju' => 'atasan'];
        $h = ['penyetuju' => 'hr'];
        $k = ['penyetuju' => 'peran:Keuangan'];
        foreach ([
            'cuti' => ['Cuti dan izin', [$a, $h], 48], 'koreksi_absen' => ['Koreksi absen', [$a], 48], 'lembur' => ['Lembur', [$a], 48], 'tukar_shift' => ['Tukar shift', [$a], 24], 'lembar_waktu' => ['Lembar waktu', [$a], 0],
            'klaim' => ['Klaim biaya', [$a, $k + ['minimal' => 500000]], 72], 'pinjaman' => ['Pinjaman', [$a, $h, $k], 0], 'gaji_di_muka' => ['Gaji di muka', [$h], 0], 'perjalanan_dinas' => ['Perjalanan dinas', [$a, $k + ['minimal' => 2000000]], 48], 'permintaan_tk' => ['Permintaan karyawan baru', [$a, $h], 0],
            'perubahan_data' => ['Perubahan data diri', [$h], 0], 'pengunduran_diri' => ['Pengunduran diri', [$a, $h], 0], 'isian_formulir' => ['Formulir', [$h], 0], 'tukar_hadiah' => ['Tukar hadiah', [$h], 0], 'minat_internal' => ['Lamaran internal', [$h], 0],
        ] as $j => [$n, $l, $b]) {
            AlurPersetujuan::firstOrCreate(['jenis' => $j], ['nama' => $n, 'langkah' => $l, 'batas_jam' => $b]);
        }
    }

    private function surat(): void
    {
        foreach ([
            ['Surat keterangan kerja', 'keterangan', "Yang bertanda tangan di bawah ini menerangkan bahwa:\n\nNama: {nama}\nNomor induk karyawan: {nik}\nJabatan: {jabatan}\nDepartemen: {departemen}\n\nadalah benar karyawan {perusahaan} sejak {tanggal_masuk} sampai surat ini dibuat.\n\nSurat ini dibuat untuk digunakan sebagaimana mestinya."],
            ['Surat tugas', 'tugas', "{perusahaan} menugaskan:\n\nNama: {nama}\nJabatan: {jabatan}\n\nuntuk melaksanakan tugas berikut:\n[tulis tugas, tempat, dan tanggalnya]\n\nDemikian surat tugas ini dibuat untuk dilaksanakan dengan penuh tanggung jawab."],
            ['Perjanjian kerja waktu tertentu', 'kontrak', "Pada hari ini, {tanggal}, {perusahaan} (Pihak Pertama) dan {nama}, beralamat di {alamat} (Pihak Kedua), sepakat membuat perjanjian kerja waktu tertentu dengan ketentuan:\n\n1. Pihak Kedua bekerja sebagai {jabatan} di departemen {departemen}.\n2. Perjanjian berlaku sejak {tanggal_masuk} sampai [tanggal berakhir].\n3. Upah pokok sebesar {gaji_pokok} per bulan, dibayar paling lambat akhir bulan.\n4. Waktu kerja, istirahat, lembur, cuti, dan jaminan sosial mengikuti peraturan perusahaan dan peraturan perundangan.\n5. Saat perjanjian berakhir, Pihak Kedua menerima uang kompensasi sesuai aturan yang berlaku.\n\n[Periksa dengan bagian hukum sebelum dipakai.]"],
            ['Surat peringatan', 'peringatan', "Surat ini ditujukan kepada:\n\nNama: {nama}\nJabatan: {jabatan}\nDepartemen: {departemen}\n\nBerdasarkan catatan kami, Saudara telah melakukan pelanggaran: [uraikan pelanggaran].\n\nKami meminta Saudara memperbaikinya. Surat peringatan ini berlaku enam bulan sejak diterbitkan."],
            ['Surat keputusan pengangkatan', 'sk', "{perusahaan} memutuskan mengangkat:\n\nNama: {nama}\nJabatan: {jabatan}\nDepartemen: {departemen}\n\nsebagai karyawan tetap terhitung mulai {tanggal}, dengan hak dan kewajiban sesuai peraturan perusahaan."],
        ] as [$n, $j, $i]) {
            TemplatSurat::firstOrCreate(['nama' => $n], ['jenis' => $j, 'isi' => $i, 'nomor_format' => '{urut}/HR/{bulan_romawi}/{tahun}']);
        }
    }

    private function orientasi(): void
    {
        $b = fn (array $x) => array_map(fn ($i) => ['judul' => $i[0], 'oleh' => $i[1], 'hari' => $i[2]], $x);
        DaftarTugasTemplat::firstOrCreate(['nama' => 'Orientasi karyawan baru'], ['jenis' => 'masuk', 'butir' => $b([['Siapkan meja, laptop, dan akun kerja', 'IT', 0], ['Lengkapi data diri, rekening, dan NPWP', 'karyawan', 1], ['Unggah KTP dan kartu keluarga', 'karyawan', 2], ['Kenalkan ke tim dan jelaskan targetnya', 'atasan', 1], ['Daftarkan BPJS Kesehatan dan Ketenagakerjaan', 'HR', 14], ['Baca peraturan perusahaan', 'karyawan', 7], ['Obrolan evaluasi 30 hari', 'atasan', 30]])]);
        DaftarTugasTemplat::firstOrCreate(['nama' => 'Serah terima karyawan keluar'], ['jenis' => 'keluar', 'butir' => $b([['Serahkan pekerjaan ke pengganti', 'karyawan', 0], ['Kembalikan laptop, kartu, dan seragam', 'karyawan', 0], ['Tutup akun kerja', 'IT', 0], ['Hitung penyelesaian hak', 'HR', 7], ['Buat surat keterangan kerja', 'HR', 7], ['Nonaktifkan BPJS', 'HR', 14]])]);
    }
}
