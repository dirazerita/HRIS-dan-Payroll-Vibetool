<?php

namespace Database\Seeders;

use App\Dukungan\Lingkup;
use App\Layanan\AlurPengajuan;
use App\Layanan\Kehadiran;
use App\Layanan\PengelolaCuti;
use App\Layanan\PenilaianKinerja;
use App\Layanan\PenilaiCv;
use App\Models;
use App\Models\Karyawan;
use App\Models\Peran;
use App\Models\PeriodeGaji;
use App\Models\User;
use App\Penggajian\MesinGaji;
use App\Penggajian\Regulasi;
use Carbon\CarbonPeriod;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/** Perusahaan contoh. Semua nama, nomor, dan alamat di sini karangan. */
class ContohSeeder extends Seeder
{
    /** @var array<string, Karyawan> */
    private array $k = [];

    private array $dep = [];

    private Models\Perusahaan $pt;

    private Models\Perusahaan $pabrik;

    public function run(): void
    {
        if (Karyawan::exists()) {
            throw new RuntimeException('Sudah ada data karyawan. Data contoh hanya bisa diisi ke aplikasi yang masih kosong.');
        }
        mt_srand(20261224);
        $this->organisasi();
        $this->karyawan();
        $this->pengguna();
        $this->kehadiran();
        $this->cuti();
        $this->keuangan();
        $this->talenta();
        $this->komunikasi();
        $this->gaji();
    }

    private function organisasi(): void
    {
        $this->pt = Models\Perusahaan::create(['nama' => 'PT Contoh Nusantara', 'npwp' => '0000000000000001', 'nitku' => '0000000000000001000000', 'alamat' => 'Jalan Contoh Raya 1', 'kota' => 'Jakarta', 'provinsi' => 'DKI Jakarta', 'telepon' => '021-000000', 'email' => 'halo@contoh.test', 'pola_hari' => 5, 'risiko_jkk' => 'sangat_rendah', 'penandatangan' => 'Ratna Kusumawardani', 'jabatan_penandatangan' => 'Direktur', 'rekening_bank' => 'BCA', 'rekening_nomor' => '0000000001', 'rekening_nama' => 'PT Contoh Nusantara']);
        $this->pabrik = Models\Perusahaan::create(['nama' => 'PT Contoh Rajut Mandiri', 'induk_id' => $this->pt->id, 'npwp' => '0000000000000002', 'nitku' => '0000000000000002000000', 'alamat' => 'Kawasan Industri Contoh Blok B', 'kota' => 'Surabaya', 'provinsi' => 'Jawa Timur', 'pola_hari' => 6, 'risiko_jkk' => 'rendah', 'sektor_dtp' => 'tekstil', 'penandatangan' => 'Ratna Kusumawardani', 'jabatan_penandatangan' => 'Direktur']);
        $a = Models\Lokasi::create(['perusahaan_id' => $this->pt->id, 'nama' => 'Kantor pusat', 'alamat' => 'Jakarta', 'lintang' => -6.200000, 'bujur' => 106.816666, 'radius' => 150]);
        $b = Models\Lokasi::create(['perusahaan_id' => $this->pabrik->id, 'nama' => 'Pabrik', 'alamat' => 'Surabaya', 'lintang' => -7.257500, 'bujur' => 112.752100, 'radius' => 250]);
        foreach ([['Direksi', $this->pt], ['Sumber daya manusia', $this->pt], ['Keuangan', $this->pt], ['Teknologi', $this->pt], ['Penjualan', $this->pt], ['Produksi', $this->pabrik], ['Gudang', $this->pabrik]] as [$n, $c]) {
            $p = Models\PusatBiaya::create(['perusahaan_id' => $c->id, 'kode' => 'PB'.str_pad((string) (count($this->dep) + 1), 2, '0', STR_PAD_LEFT), 'nama' => $n, 'anggaran_tahun' => 600_000_000]);
            $this->dep[$n] = Models\Departemen::create(['perusahaan_id' => $c->id, 'nama' => $n, 'pusat_biaya_id' => $p->id]);
        }
        foreach ([['I', 5_200_000, 6_200_000, 7_500_000], ['II', 7_000_000, 9_000_000, 11_500_000], ['III', 11_000_000, 14_500_000, 19_000_000], ['IV', 18_000_000, 24_000_000, 32_000_000], ['V', 30_000_000, 42_000_000, 60_000_000]] as $i => [$n, $x, $y, $z]) {
            Models\Grade::create(['nama' => "Golongan $n", 'urutan' => $i + 1, 'upah_min' => $x, 'upah_tengah' => $y, 'upah_maks' => $z]);
        }
        foreach ([$this->pt->id => 'Karyawan kantor', $this->pabrik->id => 'Karyawan pabrik'] as $c => $n) {
            Models\KelompokGaji::create(['perusahaan_id' => $c, 'nama' => $n, 'tanggal_mulai' => 1, 'tanggal_gajian' => 28]);
        }
        foreach (['Ruang Melati' => 8, 'Ruang Anggrek' => 4] as $n => $q) {
            Models\Ruang::create(['nama' => $n, 'lokasi_id' => $a->id, 'kapasitas' => $q, 'fasilitas' => 'Layar dan papan tulis']);
        }
    }

    private function karyawan(): void
    {
        $jab = fn (string $n, int $g, string $l) => Models\Jabatan::firstOrCreate(['nama' => $n], ['grade_id' => $g, 'level' => $l])->id;
        $lok = Models\Lokasi::pluck('id', 'nama');
        $pola = Models\PolaKerja::pluck('id', 'nama');
        $kel = Models\KelompokGaji::pluck('id', 'perusahaan_id');
        // kunci, nama, L/P, lahir, agama, ptkp, masuk, departemen, jabatan, grade, level, atasan, status, gaji, pajak
        $data = [
            ['ratna', 'Ratna Kusumawardani', 'P', '1978-04-12', 'Islam', 'K/2', '2015-01-05', 'Direksi', 'Direktur', 5, 'direktur', null, 'PKWTT', 45_000_000, 'gross_up'],
            ['dewi', 'Dewi Anggraini', 'P', '1987-09-03', 'Islam', 'K/1', '2018-03-01', 'Sumber daya manusia', 'Manajer HR', 4, 'manajer', 'ratna', 'PKWTT', 22_000_000, 'gross'],
            ['bagas', 'Bagas Prasetyo', 'L', '1995-02-17', 'Islam', 'TK/0', '2022-07-18', 'Sumber daya manusia', 'Staf HR', 2, 'staf', 'dewi', 'PKWTT', 8_500_000, 'gross'],
            ['yohana', 'Yohana Siregar', 'P', '1984-12-20', 'Kristen', 'K/2', '2017-05-02', 'Keuangan', 'Manajer Keuangan', 4, 'manajer', 'ratna', 'PKWTT', 24_500_000, 'gross'],
            ['made', 'Made Wirawan', 'L', '1993-06-08', 'Hindu', 'K/0', '2021-02-01', 'Keuangan', 'Staf Akuntansi', 2, 'staf', 'yohana', 'PKWTT', 9_000_000, 'gross'],
            ['andika', 'Andika Saputra', 'L', '1986-10-30', 'Islam', 'K/3', '2019-08-12', 'Teknologi', 'Manajer Teknologi', 4, 'manajer', 'ratna', 'PKWTT', 27_000_000, 'gross'],
            ['citra', 'Citra Maharani', 'P', '1996-01-25', 'Islam', 'TK/0', '2023-01-09', 'Teknologi', 'Pengembang Perangkat Lunak', 3, 'staf', 'andika', 'PKWTT', 14_000_000, 'gross'],
            ['felix', 'Felix Gunadi', 'L', '1998-07-14', 'Katolik', 'TK/0', '2024-03-04', 'Teknologi', 'Pengembang Perangkat Lunak', 3, 'staf', 'andika', 'PKWT', 12_500_000, 'gross'],
            ['nurul', 'Nurul Hidayah', 'P', '1999-11-02', 'Islam', 'TK/0', '2025-10-06', 'Teknologi', 'Penguji Perangkat Lunak', 2, 'staf', 'andika', 'PKWT', 8_000_000, 'gross'],
            ['surya', 'Surya Pangestu', 'L', '1985-03-19', 'Islam', 'K/2', '2018-11-01', 'Penjualan', 'Manajer Penjualan', 4, 'manajer', 'ratna', 'PKWTT', 21_000_000, 'gross'],
            ['lestari', 'Lestari Wulandari', 'P', '1994-05-27', 'Islam', 'K/1', '2021-09-13', 'Penjualan', 'Staf Penjualan', 2, 'staf', 'surya', 'PKWTT', 7_800_000, 'gross'],
            ['kevin', 'Kevin Tanjung', 'L', '1997-08-09', 'Buddha', 'TK/0', '2024-06-03', 'Penjualan', 'Staf Penjualan', 2, 'staf', 'surya', 'PKWT', 7_200_000, 'gross'],
            ['rizky', 'Rizky Firmansyah', 'L', '2001-03-31', 'Islam', 'TK/0', '2026-08-03', 'Penjualan', 'Staf Penjualan', 2, 'staf', 'surya', 'PKWT', 6_800_000, 'gross'],
            ['hendra', 'Hendra Setiawan', 'L', '1982-01-16', 'Islam', 'K/3', '2016-04-04', 'Produksi', 'Kepala Pabrik', 4, 'manajer', 'ratna', 'PKWTT', 19_500_000, 'gross'],
            ['siti', 'Siti Rahmawati', 'P', '1990-07-21', 'Islam', 'K/1', '2019-02-11', 'Produksi', 'Supervisor Produksi', 2, 'supervisor', 'hendra', 'PKWTT', 9_200_000, 'gross'],
            ['joko', 'Joko Santoso', 'L', '1992-12-05', 'Islam', 'K/2', '2020-06-15', 'Produksi', 'Operator Rajut', 1, 'staf', 'siti', 'PKWTT', 5_700_000, 'gross'],
            ['wati', 'Wati Suryani', 'P', '1996-10-11', 'Islam', 'K/0', '2022-02-07', 'Produksi', 'Operator Rajut', 1, 'staf', 'siti', 'PKWTT', 5_600_000, 'gross'],
            ['agus', 'Agus Hermawan', 'L', '1998-04-23', 'Islam', 'TK/0', '2025-01-13', 'Produksi', 'Operator Rajut', 1, 'staf', 'siti', 'PKWT', 5_550_000, 'gross'],
            ['maria', 'Maria Goreti', 'P', '1995-09-18', 'Katolik', 'TK/0', '2023-05-08', 'Produksi', 'Pengendali Mutu', 1, 'staf', 'siti', 'PKWTT', 6_100_000, 'gross'],
            ['dimas', 'Dimas Nugroho', 'L', '1991-02-28', 'Islam', 'K/1', '2021-04-19', 'Gudang', 'Kepala Gudang', 2, 'supervisor', 'hendra', 'PKWTT', 7_600_000, 'gross'],
            ['eko', 'Eko Wahyudi', 'L', '1999-06-06', 'Islam', 'TK/0', '2024-09-02', 'Gudang', 'Staf Gudang', 1, 'staf', 'dimas', 'PKWT', 5_500_000, 'gross'],
            ['slamet', 'Slamet Riyadi', 'L', '1988-08-15', 'Islam', 'K/2', '2026-02-02', 'Gudang', 'Tenaga Bongkar Muat', 1, 'staf', 'dimas', 'Harian', 0, 'gross'],
        ];
        $bank = ['BCA', 'Mandiri', 'BRI', 'BNI', 'BSI'];
        foreach ($data as $i => [$x, $n, $l, $lahir, $ag, $pt, $masuk, $dep, $j, $g, $lv, $at, $st, $gaji, $pj]) {
            $c = $this->dep[$dep]->perusahaan_id;
            $kantor = $c === $this->pt->id;
            $this->k[$x] = Karyawan::create(['perusahaan_id' => $c, 'nik_karyawan' => ($kantor ? 'CN' : 'RM').str_pad((string) ($i + 1), 4, '0', STR_PAD_LEFT), 'nama' => $n, 'panggilan' => explode(' ', $n)[0], 'email' => "$x@contoh.test", 'telepon' => '0800000'.str_pad((string) ($i + 1), 4, '0', STR_PAD_LEFT), 'jenis_kelamin' => $l, 'tempat_lahir' => $kantor ? 'Jakarta' : 'Surabaya', 'tanggal_lahir' => $lahir, 'agama' => $ag, 'status_nikah' => $pt[0] === 'K' ? 'menikah' : 'lajang', 'alamat_ktp' => 'Jalan Contoh '.($i + 1), 'alamat_domisili' => 'Jalan Contoh '.($i + 1),
                'nik_ktp' => '99'.str_pad((string) ($i + 1), 14, '0', STR_PAD_LEFT), 'npwp' => '99'.str_pad((string) ($i + 1), 14, '0', STR_PAD_LEFT), 'departemen_id' => $this->dep[$dep]->id, 'jabatan_id' => $jab($j, $g, $lv), 'lokasi_id' => $lok[$kantor ? 'Kantor pusat' : 'Pabrik'], 'atasan_id' => $at ? $this->k[$at]->id : null, 'pusat_biaya_id' => $this->dep[$dep]->pusat_biaya_id, 'kelompok_gaji_id' => $kel[$c], 'pola_kerja_id' => $pola[$kantor ? ($x === 'citra' ? 'Kantor 5 hari, jam fleksibel' : 'Kantor 5 hari') : 'Produksi 6 hari'],
                'status_kerja' => $st, 'jenis_upah' => $st === 'Harian' ? 'harian' : 'bulanan', 'upah_harian' => $st === 'Harian' ? 225_000 : 0, 'gaji_pokok' => $gaji, 'tanggal_masuk' => $masuk, 'status_ptkp' => $pt, 'metode_pajak' => $pj, 'dtp' => ! $kantor && $gaji <= 9_000_000 && $st !== 'Harian', 'bank' => $bank[$i % 5], 'rekening' => '000'.str_pad((string) ($i + 1), 7, '0', STR_PAD_LEFT), 'rekening_nama' => $n, 'bpjs_kes' => '000'.str_pad((string) ($i + 1), 10, '0', STR_PAD_LEFT), 'bpjs_tk' => '00'.str_pad((string) ($i + 1), 9, '0', STR_PAD_LEFT),
                'kontak_darurat' => 'Keluarga '.explode(' ', $n)[0], 'kontak_darurat_telepon' => '08000009999', 'kontak_darurat_hubungan' => 'Keluarga', 'pin_mesin' => (string) (101 + $i), 'kode_kartu' => 'KARTU'.str_pad((string) ($i + 1), 4, '0', STR_PAD_LEFT), 'status' => 'aktif']);
            if ($st === 'PKWT') {
                $mulai = Carbon::parse($masuk);
                Models\Kontrak::create(['karyawan_id' => $this->k[$x]->id, 'nomor' => sprintf('%03d/PKWT/%d', $i + 1, $mulai->year), 'jenis' => 'PKWT', 'mulai' => $mulai, 'selesai' => $x === 'kevin' ? '2027-01-20' : ($mulai->year < 2025 ? '2027-03-31' : $mulai->copy()->addYears(2)->subDay()), 'status' => 'aktif']);
            }
            for ($t = 1; $t <= (int) substr($pt, -1); $t++) {
                Models\Keluarga::create(['karyawan_id' => $this->k[$x]->id, 'nama' => "Anak {$t} ".explode(' ', $n)[0], 'hubungan' => 'anak', 'tanggal_lahir' => (2012 + $t * 3).'-06-01', 'tanggungan' => true, 'ikut_bpjs' => true]);
            }
        }
        foreach (['Direksi' => 'ratna', 'Sumber daya manusia' => 'dewi', 'Keuangan' => 'yohana', 'Teknologi' => 'andika', 'Penjualan' => 'surya', 'Produksi' => 'hendra', 'Gudang' => 'dimas'] as $d => $o) {
            $this->dep[$d]->update(['kepala_id' => $this->k[$o]->id]);
        }
        $kom = Models\KomponenGaji::pluck('id', 'kode');
        foreach ($this->k as $n => $o) {
            $isi = match (true) {
                $o->status_kerja === 'Harian' => ['TUNJ_MAKAN' => 0],
                in_array($o->jabatan->level, ['direktur', 'manajer'], true) => ['TUNJ_JABATAN' => (int) round($o->gaji_pokok * .15, -5), 'TUNJ_KOMUNIKASI' => 500_000],
                $o->perusahaan_id === $this->pabrik->id => ['TUNJ_MAKAN' => 0, 'TUNJ_TRANSPOR' => 0, 'PREMI_HADIR' => 0, 'SERIKAT' => 0],
                default => ['TUNJ_MAKAN' => 40_000, 'TUNJ_TRANSPOR' => 30_000, 'TUNJ_KOMUNIKASI' => 200_000],
            };
            foreach ($isi as $c => $nom) {
                Models\KomponenKaryawan::create(['karyawan_id' => $o->id, 'komponen_gaji_id' => $kom[$c], 'nominal' => $nom]);
            }
        }
        Lingkup::segarkan();
        // Kenaikan gaji yang tercatat
        foreach (['citra' => 12_800_000, 'lestari' => 7_300_000, 'joko' => 5_400_000] as $n => $lama) {
            Models\RiwayatKarier::create(['karyawan_id' => $this->k[$n]->id, 'jenis' => 'kenaikan_gaji', 'berlaku' => '2026-01-01', 'gaji_lama' => $lama, 'gaji_baru' => $this->k[$n]->gaji_pokok, 'alasan' => 'Kenaikan tahunan 2026', 'diterapkan' => true]);
        }
        foreach ([['Laptop 14 inci', 'Laptop', 'citra', 16_000_000], ['Laptop 14 inci', 'Laptop', 'felix', 15_500_000], ['HP kerja', 'HP', 'surya', 4_500_000], ['Proyektor', 'Alat kerja', null, 7_000_000]] as $i => [$n, $kt, $o, $h]) {
            $a = Models\Aset::create(['perusahaan_id' => $this->pt->id, 'kode' => 'AS-'.str_pad((string) ($i + 1), 3, '0', STR_PAD_LEFT), 'nama' => $n, 'kategori' => $kt, 'tanggal_beli' => '2025-02-10', 'nilai_beli' => $h, 'status' => $o ? 'dipakai' : 'tersedia', 'pemegang_id' => $o ? $this->k[$o]->id : null]);
            $o && Models\SerahAset::create(['aset_id' => $a->id, 'karyawan_id' => $this->k[$o]->id, 'diserahkan' => '2025-02-12', 'kondisi_serah' => 'Baik']);
        }
    }

    private function pengguna(): void
    {
        $p = Peran::pluck('id', 'nama');
        foreach ([['pemilik', 'ratna', 'Pemilik'], ['hr', 'dewi', 'HR'], ['keuangan', 'yohana', 'Keuangan'], ['atasan', 'andika', 'Atasan'], ['karyawan', 'citra', 'Karyawan']] as [$e, $o, $r]) {
            User::create(['nama' => $this->k[$o]->nama, 'email' => "$e@contoh.test", 'password' => 'demo12345', 'peran_id' => $p[$r], 'karyawan_id' => $this->k[$o]->id, 'aktif' => true]);
        }
        foreach (['surya' => 'Atasan', 'hendra' => 'Atasan', 'siti' => 'Atasan', 'felix' => 'Karyawan', 'joko' => 'Karyawan', 'lestari' => 'Karyawan'] as $o => $r) {
            User::create(['nama' => $this->k[$o]->nama, 'email' => "$o@contoh.test", 'password' => 'demo12345', 'peran_id' => $p[$r], 'karyawan_id' => $this->k[$o]->id, 'aktif' => true]);
        }
    }

    /** Absen sepanjang tahun berjalan. Sebagian orang punya pola telat supaya laporan punya isi. */
    private function kehadiran(): void
    {
        $awal = Carbon::create(2026, 1, 1);
        $cuti = ['citra' => ['2026-06-15', '2026-06-19'], 'joko' => ['2026-07-06', '2026-07-08']];
        foreach ($this->k as $n => $k) {
            $k->load('polaKerja', 'perusahaan', 'lokasi');
            $baris = [];
            foreach (CarbonPeriod::create($k->tanggal_masuk->max($awal), today()->subDay()) as $d) {
                $tgl = $d->toDateString();
                $j = Kehadiran::jadwal($k, $tgl, null, true);
                if (! $j['shift'] || $j['libur'] || (isset($cuti[$n]) && $tgl >= $cuti[$n][0] && $tgl <= $cuti[$n][1]) || ($n === 'kevin' && $tgl === '2026-12-08') || ($n === 'agus' && in_array($tgl, ['2026-11-12', '2026-12-10'], true))) {
                    continue;
                }
                $telat = mt_rand(1, 100) <= (['kevin' => 28, 'rizky' => 16, 'agus' => 12][$n] ?? 3);
                $m = Carbon::parse("$tgl {$j['shift']->masuk}")->addMinutes($telat ? mt_rand(12, 48) : mt_rand(-22, 6));
                $p = Carbon::parse("$tgl {$j['shift']->pulang}")->addMinutes(mt_rand(1, 35));
                $a = new Models\Absensi(['karyawan_id' => $k->id, 'tanggal' => $tgl, 'masuk' => $m, 'pulang' => $p, 'masuk_lintang' => $k->lokasi->lintang + mt_rand(-40, 40) / 100000, 'masuk_bujur' => $k->lokasi->bujur + mt_rand(-40, 40) / 100000, 'masuk_akurasi' => mt_rand(6, 30), 'masuk_jarak' => mt_rand(4, 60), 'lokasi_id' => $k->lokasi_id, 'metode' => $k->perusahaan_id === $this->pabrik->id ? 'mesin' : 'web', 'mode' => 'kantor']);
                Kehadiran::hitung($a, $k);
                $baris[] = ['tanda' => null, ...$a->getAttributes(), 'created_at' => $m, 'updated_at' => $p];
            }
            foreach (array_chunk($baris, 200) as $b) {
                DB::table('absensi')->insert($b);
            }
        }
        foreach ($cuti as $n => [$m, $s]) {
            $x = Models\Cuti::create(['karyawan_id' => $this->k[$n]->id, 'jenis_cuti_id' => Models\JenisCuti::where('kode', 'TAHUNAN')->value('id'), 'mulai' => $m, 'selesai' => $s, 'hari' => PengelolaCuti::hitungHari($this->k[$n], Models\JenisCuti::where('kode', 'TAHUNAN')->first(), Carbon::parse($m), Carbon::parse($s)), 'alasan' => 'Liburan keluarga', 'status' => 'disetujui']);
            Models\MutasiCuti::create(['karyawan_id' => $x->karyawan_id, 'jenis_cuti_id' => $x->jenis_cuti_id, 'tahun' => 2026, 'jenis' => 'pakai', 'jumlah' => -$x->hari, 'tanggal' => $m, 'cuti_id' => $x->id, 'keterangan' => 'Cuti tahunan']);
        }
        // Jadwal shift bergilir tim produksi bulan depan
        $s = Models\Shift::pluck('id', 'kode');
        foreach (['joko' => 'P', 'wati' => 'S', 'agus' => 'M'] as $n => $kode) {
            foreach (CarbonPeriod::create(today()->addWeek()->startOfWeek(), today()->addWeek()->endOfWeek()) as $d) {
                Models\Jadwal::create(['karyawan_id' => $this->k[$n]->id, 'tanggal' => $d->toDateString(), 'shift_id' => $d->isSunday() ? null : $s[$kode], 'libur' => $d->isSunday(), 'terbit' => true]);
            }
        }
        Models\ShiftTerbuka::create(['shift_id' => $s['S'], 'lokasi_id' => $this->k['joko']->lokasi_id, 'tanggal' => today()->addDays(9)->toDateString(), 'kebutuhan' => 2, 'insentif' => 75000, 'catatan' => 'Pesanan akhir tahun', 'status' => 'dibuka']);
    }

    private function ajukan(string $jenis, array $isi): Models\Dasar
    {
        $x = (AlurPengajuan::JENIS[$jenis][0])::create([...$isi, 'status' => 'diajukan']);
        AlurPengajuan::mulai($jenis, $x);

        return $x;
    }

    private function cuti(): void
    {
        PengelolaCuti::berikanJatah(2026);
        $t = Models\JenisCuti::pluck('id', 'kode');
        $depan = today()->addWeeks(3)->startOfWeek();
        $this->ajukan('cuti', ['karyawan_id' => $this->k['felix']->id, 'jenis_cuti_id' => $t['TAHUNAN'], 'mulai' => $depan, 'selesai' => $depan->copy()->addDays(2), 'hari' => 3, 'alasan' => 'Acara keluarga']);
        $this->ajukan('cuti', ['karyawan_id' => $this->k['citra']->id, 'jenis_cuti_id' => $t['TAHUNAN'], 'mulai' => $depan->copy()->addWeek(), 'selesai' => $depan->copy()->addWeek(), 'hari' => 1, 'alasan' => 'Mengurus surat']);
        $this->ajukan('koreksi_absen', ['karyawan_id' => $this->k['kevin']->id, 'tanggal' => '2026-12-08', 'masuk' => '08:05', 'pulang' => '17:10', 'alasan' => 'Bertemu klien di luar kantor, lupa absen']);
        foreach (['joko' => ['2026-12-05', 'libur_6_hari', '08:00', '12:00', 4], 'wati' => ['2026-12-15', 'hari_kerja', '15:00', '18:00', 3], 'citra' => ['2026-12-16', 'hari_kerja', '17:00', '19:00', 2]] as $n => [$tgl, $h, $m, $s, $jam]) {
            Models\Lembur::create(['karyawan_id' => $this->k[$n]->id, 'tanggal' => $tgl, 'mulai' => $m, 'selesai' => $s, 'jam' => $jam, 'jenis_hari' => $n === 'joko' ? 'hari_kerja' : $h, 'kompensasi' => 'uang', 'alasan' => 'Mengejar tenggat', 'persetujuan_karyawan' => true, 'status' => 'disetujui']);
        }
        $this->ajukan('lembur', ['karyawan_id' => $this->k['felix']->id, 'tanggal' => today()->addDays(5), 'mulai' => '17:00', 'selesai' => '20:00', 'jam' => 3, 'jenis_hari' => 'hari_kerja', 'alasan' => 'Rilis akhir tahun', 'persetujuan_karyawan' => true]);
    }

    private function keuangan(): void
    {
        $j = Models\JenisKlaim::pluck('id', 'nama');
        Models\Klaim::create(['karyawan_id' => $this->k['lestari']->id, 'jenis_klaim_id' => $j['Transportasi'], 'tanggal' => '2026-12-09', 'penjual' => 'Taksi Contoh', 'jumlah' => 185_000, 'uraian' => 'Kunjungan klien', 'status' => 'disetujui']);
        $this->ajukan('klaim', ['karyawan_id' => $this->k['citra']->id, 'jenis_klaim_id' => $j['Kacamata'], 'tanggal' => '2026-12-14', 'penjual' => 'Optik Contoh', 'jumlah' => 850_000]);
        $p = Models\Pinjaman::create(['karyawan_id' => $this->k['joko']->id, 'jenis' => 'kasbon', 'jumlah' => 3_000_000, 'tenor' => 6, 'mulai_potong' => '2026-10-28', 'alasan' => 'Biaya sekolah', 'status' => 'disetujui']);
        MesinGaji::jadwalkanPinjaman($p);
        $this->ajukan('perjalanan_dinas', ['karyawan_id' => $this->k['lestari']->id, 'tujuan' => 'Bandung', 'mulai' => today()->addDays(14), 'selesai' => today()->addDays(15), 'keperluan' => 'Presentasi ke calon klien', 'transportasi' => 'kereta', 'anggaran' => 1_800_000]);
        foreach (['lestari' => 3_500_000, 'kevin' => 2_100_000] as $n => $x) {
            Models\PenghasilanLain::create(['karyawan_id' => $this->k[$n]->id, 'jenis' => 'komisi', 'nama' => 'Komisi penjualan November', 'nominal' => $x, 'tanggal' => '2026-12-05', 'status' => 'siap']);
        }
    }

    private function talenta(): void
    {
        $s = Models\SiklusKinerja::create(['nama' => 'Penilaian 2026', 'mulai' => '2026-01-01', 'selesai' => '2026-12-31', 'status' => 'disiapkan', 'pertanyaan' => [['tanya' => 'Menyelesaikan pekerjaan sesuai janji'], ['tanya' => 'Bekerja sama dengan rekan'], ['tanya' => 'Mencari jalan keluar saat ada masalah'], ['tanya' => 'Berkomunikasi dengan jelas']]]);
        foreach (['citra' => [['Fitur selesai tepat waktu', '%', 90, 94, 60], ['Kesalahan di aplikasi', 'per bulan', 5, 3, 40, 'turun']], 'felix' => [['Fitur selesai tepat waktu', '%', 90, 81, 60], ['Kesalahan di aplikasi', 'per bulan', 5, 6, 40, 'turun']], 'nurul' => [['Uji sebelum rilis', '%', 95, 96, 100]], 'lestari' => [['Penjualan', 'juta rupiah', 1200, 1310, 100]], 'kevin' => [['Penjualan', 'juta rupiah', 1000, 690, 100]], 'made' => [['Laporan bulanan selesai', 'hari kerja', 5, 5, 100, 'turun']], 'siti' => [['Hasil produksi', 'ribu potong', 240, 251, 70], ['Barang cacat', '%', 2, 1.8, 30, 'turun']]] as $n => $daftar) {
            foreach ($daftar as $x) {
                Models\Kpi::create(['karyawan_id' => $this->k[$n]->id, 'siklus_kinerja_id' => $s->id, 'nama' => $x[0], 'satuan' => $x[1], 'target' => $x[2], 'realisasi' => $x[3], 'bobot' => $x[4], 'arah' => $x[5] ?? 'naik']);
            }
        }
        $komp = Models\Kompetensi::pluck('id', 'nama');
        foreach (['Pengembang Perangkat Lunak' => ['Mengolah data' => 4, 'Kerja sama' => 3], 'Staf Penjualan' => ['Komunikasi' => 4, 'Pelayanan' => 4], 'Manajer Teknologi' => ['Memimpin tim' => 4, 'Mengelola proyek' => 4]] as $jb => $b) {
            foreach ($b as $c => $t) {
                Models\KompetensiJabatan::create(['jabatan_id' => Models\Jabatan::where('nama', $jb)->value('id'), 'kompetensi_id' => $komp[$c], 'tingkat' => $t]);
            }
        }
        foreach (['citra' => ['Mengolah data' => 4, 'Kerja sama' => 4], 'felix' => ['Mengolah data' => 3, 'Kerja sama' => 3], 'lestari' => ['Komunikasi' => 4, 'Pelayanan' => 5], 'kevin' => ['Komunikasi' => 3, 'Pelayanan' => 2], 'andika' => ['Memimpin tim' => 4, 'Mengelola proyek' => 3]] as $n => $b) {
            foreach ($b as $c => $t) {
                Models\KompetensiKaryawan::create(['karyawan_id' => $this->k[$n]->id, 'kompetensi_id' => $komp[$c], 'tingkat' => $t, 'dinilai_pada' => '2026-06-30']);
            }
        }
        PenilaianKinerja::bagikan($s->refresh());
        foreach (Models\Penilaian::with('karyawan')->where('siklus_kinerja_id', $s->id)->get() as $p) {
            if ($p->penilai_id === $this->k['citra']->id || $p->penilai_id === $this->k['andika']->id) {
                continue; // sisakan supaya akun contoh punya sesuatu untuk diisi
            }
            $jawab = array_map(fn () => mt_rand(3, 5), $s->pertanyaan);
            $p->update(['jawaban' => $jawab, 'nilai' => array_sum($jawab) / count($jawab) / 5 * 100, 'kekuatan' => 'Bisa diandalkan', 'status' => 'selesai']);
        }
        $t = Models\Tujuan::create(['judul' => 'Aplikasi pelanggan dipakai setiap hari', 'periode' => '2027 Q1', 'tingkat' => 'departemen', 'departemen_id' => $this->dep['Teknologi']->id, 'karyawan_id' => $this->k['andika']->id]);
        $o = Models\Tujuan::create(['induk_id' => $t->id, 'judul' => 'Waktu buka aplikasi lebih cepat', 'periode' => '2027 Q1', 'tingkat' => 'individu', 'karyawan_id' => $this->k['citra']->id]);
        Models\HasilKunci::create(['tujuan_id' => $o->id, 'judul' => 'Waktu buka halaman utama', 'awal' => 4.2, 'target' => 1.5, 'sekarang' => 3.1, 'satuan' => 'detik']);
        Models\HasilKunci::create(['tujuan_id' => $o->id, 'judul' => 'Pengguna harian', 'awal' => 1200, 'target' => 3000, 'sekarang' => 1750, 'satuan' => 'orang']);
        Models\Pengembangan::create(['karyawan_id' => $this->k['citra']->id, 'sasaran' => 'Siap memimpin proyek kecil', 'kegiatan' => 'Mendampingi satu proyek bersama manajer', 'mentor_id' => $this->k['andika']->id, 'tenggat' => '2027-06-30', 'kemajuan' => 30]);
        Models\Suksesi::create(['posisi_kunci' => 'Manajer Teknologi', 'pemegang_id' => $this->k['andika']->id, 'calon_id' => $this->k['citra']->id, 'kesiapan' => '1-2_tahun', 'risiko_keluar' => 'sedang']);

        $soal = [['tanya' => 'Apa yang dilakukan bila menerima tautan mencurigakan?', 'pilihan' => ['Langsung dibuka', 'Diabaikan dan dilaporkan ke tim IT', 'Diteruskan ke rekan'], 'kunci' => 2], ['tanya' => 'Kata sandi yang baik adalah', 'pilihan' => ['Tanggal lahir', 'Nama perusahaan', 'Kalimat panjang yang hanya Anda tahu'], 'kunci' => 3]];
        $c = Models\Kursus::create(['judul' => 'Keamanan data di tempat kerja', 'ringkasan' => 'Cara menjaga data pelanggan dan akun kerja.', 'wajib' => true, 'durasi_menit' => 20, 'nilai_lulus' => 70, 'soal' => $soal, 'status' => 'terbit']);
        Models\Materi::create(['kursus_id' => $c->id, 'judul' => 'Kenapa data harus dijaga', 'jenis' => 'teks', 'isi' => "Data pelanggan dan karyawan adalah titipan.\n\nBagikan hanya kepada orang yang membutuhkannya untuk bekerja, dan simpan di tempat yang disediakan perusahaan.", 'urutan' => 1]);
        Models\Materi::create(['kursus_id' => $c->id, 'judul' => 'Mengenali pesan tipuan', 'jenis' => 'teks', 'isi' => "Pesan tipuan biasanya mendesak dan meminta kata sandi atau uang.\n\nPeriksa alamat pengirim. Bila ragu, tanyakan langsung ke orangnya lewat jalur lain.", 'urutan' => 2]);
        $pel = Models\Pelatihan::create(['nama' => 'Dasar pertolongan pertama', 'penyelenggara' => 'Tim K3', 'jenis' => 'internal', 'mulai' => today()->addDays(20), 'selesai' => today()->addDays(20), 'tempat' => 'Ruang Melati', 'kuota' => 15, 'status' => 'dibuka']);
        Models\PesertaPelatihan::create(['pelatihan_id' => $pel->id, 'karyawan_id' => $this->k['siti']->id]);
        Models\Sertifikat::create(['karyawan_id' => $this->k['dimas']->id, 'nama' => 'Operator forklift', 'penerbit' => 'Lembaga Contoh', 'terbit' => '2024-01-20', 'kedaluwarsa' => '2027-01-20']);

        $l = Models\Lowongan::create(['perusahaan_id' => $this->pt->id, 'judul' => 'Desainer Produk', 'slug' => 'desainer-produk', 'departemen_id' => $this->dep['Teknologi']->id, 'lokasi' => 'Jakarta', 'jenis_kerja' => 'PKWT', 'uraian' => "Merancang tampilan aplikasi web dan HP.\nBekerja bersama pengembang dan tim penjualan.", 'syarat' => "Pengalaman paling sedikit 2 tahun.\nTerbiasa memakai Figma.\nPunya portofolio.", 'kata_kunci' => "figma\nportofolio\nriset pengguna\nprototipe", 'gaji_min' => 9_000_000, 'gaji_maks' => 13_000_000, 'tampil_gaji' => true, 'kuota' => 1, 'tutup' => today()->addDays(40), 'status' => 'tayang']);
        Models\Lowongan::create(['perusahaan_id' => $this->pabrik->id, 'judul' => 'Teknisi Mesin Rajut', 'slug' => 'teknisi-mesin-rajut', 'departemen_id' => $this->dep['Produksi']->id, 'lokasi' => 'Surabaya', 'jenis_kerja' => 'PKWT', 'uraian' => 'Merawat dan memperbaiki mesin rajut.', 'syarat' => 'Lulusan SMK teknik mesin atau pengalaman setara.', 'kata_kunci' => "mesin\nperawatan\nrajut", 'kuota' => 2, 'status' => 'tayang']);
        foreach ([['Alya Permata', 3, 'figma, riset pengguna, prototipe, portofolio', 'wawancara', 11_000_000], ['Bima Aditya', 1, 'figma, ilustrasi', 'disaring', 8_500_000], ['Clara Hartono', 5, 'figma, portofolio, prototipe', 'penawaran', 13_500_000], ['Doni Kurnia', 0, 'canva', 'masuk', 6_000_000]] as $i => [$n, $th, $ahli, $tahap, $harap]) {
            $p = Models\Pelamar::create(['nama' => $n, 'email' => Str::slug($n, '.').'@contoh.test', 'telepon' => '0800001000'.$i, 'kota' => 'Jakarta', 'pendidikan' => 'S1 Desain Komunikasi Visual', 'pengalaman_tahun' => $th, 'keahlian' => $ahli, 'persetujuan_data' => now(), 'hapus_setelah' => today()->addYear()]);
            $x = Models\Lamaran::create(['lowongan_id' => $l->id, 'pelamar_id' => $p->id, 'tahap' => $tahap, 'token' => Str::random(40), 'gaji_harapan' => $harap, 'masuk_tahap_pada' => now()->subDays($i + 1)]);
            PenilaiCv::nilai($x);
            if ($tahap === 'wawancara') {
                Models\Wawancara::create(['lamaran_id' => $x->id, 'waktu' => today()->addDays(5)->setTime(10, 0), 'durasi_menit' => 60, 'cara' => 'video', 'pewawancara_id' => $this->k['andika']->id]);
            } elseif ($tahap === 'penawaran') {
                Models\Penawaran::create(['lamaran_id' => $x->id, 'gaji_pokok' => 12_500_000, 'tunjangan' => 700_000, 'mulai_kerja' => today()->addMonth(), 'berlaku_sampai' => today()->addDays(7), 'status_kerja' => 'PKWT', 'status' => 'terkirim', 'token' => Str::random(40)]);
            }
        }
        Models\Tes::create(['nama' => 'Tes logika singkat', 'jenis' => 'logika', 'durasi_menit' => 15, 'nilai_lulus' => 70, 'soal' => [['tanya' => 'Angka berikutnya: 2, 4, 8, 16', 'pilihan' => ['18', '24', '32'], 'kunci' => 3], ['tanya' => 'Semua mawar adalah bunga. Sebagian bunga cepat layu. Maka', 'pilihan' => ['Semua mawar cepat layu', 'Belum tentu mawar cepat layu', 'Tidak ada mawar yang layu'], 'kunci' => 2]]]);
    }

    private function komunikasi(): void
    {
        $hr = User::where('email', 'hr@contoh.test')->value('id');
        Models\Pengumuman::create(['judul' => 'Libur Natal dan Tahun Baru', 'isi' => "Kantor libur pada 24 sampai 25 Desember 2026 dan 1 Januari 2027.\n\nTim produksi mengikuti jadwal masing-masing.", 'kategori' => 'umum', 'sematkan' => true, 'terbit_pada' => now()->subDays(6), 'dibuat_oleh' => $hr]);
        Models\Pengumuman::create(['judul' => 'Aturan baru cuti melahirkan', 'isi' => "Sejak UU 27/2026 berlaku pada 28 Oktober 2026, cuti melahirkan bisa diambil sampai enam bulan.\n\nTiga bulan pertama dan bulan keempat dibayar penuh, bulan kelima dan keenam 75%.", 'kategori' => 'kebijakan', 'wajib_baca' => true, 'terbit_pada' => now()->subDays(20), 'dibuat_oleh' => $hr]);
        foreach ([['Jam kerja dan kehadiran', 'kebijakan', "Jam kerja kantor 08.00 sampai 17.00, Senin sampai Jumat, dengan istirahat satu jam.\n\nAbsen dilakukan lewat HP di area kantor. Telat lebih dari 10 menit dicatat. Bila lupa absen, ajukan koreksi absen paling lambat tiga hari.", true], ['Lembur', 'kebijakan', "Lembur harus disetujui atasan sebelum dikerjakan. Paling lama 4 jam sehari dan 18 jam seminggu.\n\nUpah lembur dihitung 1,5 kali upah sejam untuk jam pertama dan 2 kali untuk jam berikutnya.", false], ['Cara mengajukan cuti', 'panduan', "Buka Pengajuan, pilih Cuti dan izin, lalu isi tanggalnya.\n\nAtasan dan HR akan menyetujui. Sisa cuti terlihat di Beranda.", false]] as [$j, $k, $i, $w]) {
            Models\Artikel::create(['judul' => $j, 'kategori' => $k, 'isi' => $i, 'versi' => '1.0', 'berlaku' => '2026-01-01', 'wajib_setuju' => $w, 'terbit' => true]);
        }
        Models\Survei::create(['judul' => 'Kabar tim akhir tahun', 'uraian' => 'Dua menit saja.', 'jenis' => 'enps', 'anonim' => true, 'mulai' => today()->subDays(3), 'selesai' => today()->addDays(14), 'status' => 'dibuka', 'pertanyaan' => [['tanya' => 'Seberapa mungkin Anda mengajak teman bekerja di sini?', 'jenis' => 'nps'], ['tanya' => 'Beban kerja saya masuk akal', 'jenis' => 'skala'], ['tanya' => 'Apa yang paling perlu diperbaiki?', 'jenis' => 'teks']]]);
        foreach ([['Voucher belanja Rp100.000', 200, 10], ['Pulang satu jam lebih awal', 80, 50]] as [$n, $p, $s]) {
            Models\Hadiah::create(['nama' => $n, 'poin' => $p, 'stok' => $s]);
        }
        Models\UmpanBalik::create(['dari_id' => $this->k['andika']->id, 'ke_id' => $this->k['citra']->id, 'jenis' => 'pujian', 'isi' => 'Terima kasih sudah membereskan rilis minggu lalu.', 'terbuka' => true, 'poin' => 40, 'lencana' => 'Kerja sama']);
        $x = Models\Kiriman::create(['karyawan_id' => $this->k['siti']->id, 'isi' => 'Tim produksi mencapai target bulan ini. Terima kasih semuanya!']);
        Models\Komentar::create(['kiriman_id' => $x->id, 'karyawan_id' => $this->k['hendra']->id, 'isi' => 'Kerja bagus.']);
        foreach ($this->k as $k) {
            for ($i = 1; $i <= 10; $i++) {
                if (mt_rand(0, 2) && ! ($k->is($this->k['citra']) && $i === 0)) {
                    Models\SuasanaHati::create(['karyawan_id' => $k->id, 'tanggal' => today()->subDays($i)->toDateString(), 'nilai' => mt_rand(2, 5)]);
                }
            }
        }
        Models\Tiket::create(['karyawan_id' => $this->k['joko']->id, 'nomor' => 'HR-2612-001', 'kategori' => 'bpjs', 'judul' => 'Menambah anak ke BPJS', 'isi' => 'Bagaimana cara menambahkan anak kedua saya ke BPJS Kesehatan?', 'status' => 'baru']);
        $p = Models\Proyek::create(['perusahaan_id' => $this->pt->id, 'kode' => 'APP', 'nama' => 'Aplikasi pelanggan', 'klien' => 'Internal', 'mulai' => '2026-09-01', 'penanggung_jawab_id' => $this->k['andika']->id, 'anggaran_jam' => 800]);
        foreach ([['Rancang ulang halaman utama', 'citra', 'dikerjakan', 4], ['Uji pembayaran', 'nurul', 'rencana', 9], ['Perbaiki notifikasi', 'felix', 'ditinjau', -1], ['Siapkan rilis', 'citra', 'rencana', 12]] as [$j, $o, $s, $h]) {
            Models\Tugas::create(['proyek_id' => $p->id, 'judul' => $j, 'karyawan_id' => $this->k[$o]->id, 'status' => $s, 'tenggat' => today()->addDays($h)]);
        }
        Models\Formulir::create(['nama' => 'Permintaan kartu nama', 'kolom' => [['label' => 'Nama di kartu', 'jenis' => 'teks', 'wajib' => true], ['label' => 'Jumlah', 'jenis' => 'angka', 'wajib' => true]]]);
        Models\Otomasi::create(['nama' => 'Kabari HR saat telat lebih dari 30 menit', 'pemicu' => 'absen.telat', 'syarat' => [['kolom' => 'telat_menit', 'tanda' => 'lebih', 'nilai' => '30']], 'aksi' => [['jenis' => 'kabari_hr', 'pesan' => '{nama} telat lebih dari 30 menit hari ini']]]);
        Models\InsidenK3::create(['karyawan_id' => $this->k['agus']->id, 'waktu' => '2026-12-02 10:20', 'tempat' => 'Lini rajut 2', 'jenis' => 'nyaris_celaka', 'tingkat' => 'ringan', 'uraian' => 'Lantai licin karena tumpahan oli.', 'status' => 'diselidiki']);
    }

    /** Januari sampai November memakai mesin gaji yang sama dengan aplikasi, Desember dibiarkan menunggu diajukan. */
    private function gaji(): void
    {
        $hr = User::where('email', 'hr@contoh.test')->value('id');
        $keu = User::where('email', 'keuangan@contoh.test')->value('id');
        $tutup = function (PeriodeGaji $p, bool $bayar = true) use ($hr, $keu) {
            (new MesinGaji($p))->hitung();
            $p->refresh();
            if (! $bayar) {
                return;
            }
            $p->update(['status' => 'diajukan', 'diajukan_oleh' => $hr]);
            MesinGaji::setujui($p, User::find($keu));
            $p->update(['status' => 'dibayar', 'dibayar_pada' => $p->tanggal_bayar, 'dibayar_oleh' => $keu, 'bukti_bayar' => 'DATA CONTOH, tidak ada transfer', 'terbit' => true]);
            $p->slipGaji()->update(['status_bayar' => 'dibayar']);
        };
        foreach ([$this->pt, $this->pabrik] as $c) {
            Regulasi::segarkan();
            for ($b = 1; $b <= 12; $b++) {
                $m = Carbon::create(2026, $b, 1);
                $singkat = $c->is($this->pt) ? 'kantor' : 'pabrik';
                if ($b === 3) {
                    $tutup(PeriodeGaji::create(['perusahaan_id' => $c->id, 'nama' => "THR Idulfitri 2026 $singkat", 'jenis' => 'thr', 'tahun' => 2026, 'bulan' => 3, 'mulai' => '2026-03-01', 'selesai' => '2026-03-31', 'tanggal_bayar' => '2026-03-12', 'hari_raya' => 'Idulfitri', 'tanggal_acuan' => '2026-03-21']));
                }
                if ($b === 12) {
                    $tutup(PeriodeGaji::create(['perusahaan_id' => $c->id, 'nama' => "THR Natal 2026 $singkat", 'jenis' => 'thr', 'tahun' => 2026, 'bulan' => 12, 'mulai' => '2026-12-01', 'selesai' => '2026-12-31', 'tanggal_bayar' => '2026-12-16', 'hari_raya' => 'Natal', 'tanggal_acuan' => '2026-12-25']));
                }
                $tutup(PeriodeGaji::create(['perusahaan_id' => $c->id, 'nama' => 'Gaji '.tgl($m, 'MMMM YYYY').' '.$singkat, 'jenis' => 'gaji', 'tahun' => 2026, 'bulan' => $b, 'mulai' => $m->toDateString(), 'selesai' => $m->copy()->endOfMonth()->toDateString(), 'tanggal_bayar' => $m->copy()->day(28)->toDateString()]), $b < 12);
            }
        }
    }
}
