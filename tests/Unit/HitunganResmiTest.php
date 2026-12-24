<?php

namespace Tests\Unit;

use App\Penggajian\Bpjs;
use App\Penggajian\HakKaryawan;
use App\Penggajian\Lembur;
use App\Penggajian\Pph21;
use App\Penggajian\Regulasi;
use App\Penggajian\Rumus;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Contoh bernama Tuan A dan seterusnya diambil dari lampiran PMK 168/2023. */
class HitunganResmiTest extends TestCase
{
    private function pph(string $tgl = '2024-06-30'): Pph21
    {
        return new Pph21(Regulasi::dariBerkas($tgl));
    }

    public function test_tabel_ter_lengkap_dan_naik(): void
    {
        $ter = Regulasi::dariBerkas('2024-01-31')->ambil('ter');
        foreach (['A' => 44, 'B' => 40, 'C' => 41] as $k => $n) {
            $this->assertCount($n, $ter[$k]);
            for ($i = 1; $i < $n; $i++) {
                $this->assertGreaterThan($ter[$k][$i - 1][1], $ter[$k][$i][1]);
                if ($ter[$k][$i][0] !== null) {
                    $this->assertGreaterThan($ter[$k][$i - 1][0], $ter[$k][$i][0]);
                }
            }
            $this->assertSame([null, 34], $ter[$k][$n - 1]);
        }
    }

    public function test_tuan_a_setahun_penuh(): void
    {
        $p = $this->pph();
        $bruto = [30_080_000, 35_080_000, 30_080_000, 30_080_000, 35_080_000, 30_080_000, 50_080_000, 30_080_000, 30_080_000, 30_080_000, 30_080_000];
        $pajak = array_map(fn ($b) => $p->bulanan('K/0', $b), $bruto);
        $this->assertSame([3_910_400, 4_911_200, 3_910_400, 3_910_400, 4_911_200, 3_910_400, 9_014_400, 3_910_400, 3_910_400, 3_910_400, 3_910_400], $pajak);
        $h = $p->masaTerakhir('K/0', 450_960_000, 12, 1_200_000, 2_400_000, array_sum($pajak));
        $this->assertSame([441_360_000, 382_860_000, 64_715_000, 14_595_000], [$h['neto'], $h['pkp'], $h['pph_setahun'], $h['pph_masa_ini']]);
    }

    public function test_tuan_b_c_mulai_september(): void
    {
        $p = $this->pph();
        $this->assertSame(1_085_000, $p->bulanan('TK/0', 15_500_000));
        $this->assertSame(-2_975_000, $p->masaTerakhir('TK/0', 62_000_000, 4, 400_000, 0, 3_255_000)['pph_masa_ini']);
        $c = $p->masaTerakhir('TK/0', 62_000_000, 4, 0, 3_100_000, 3_255_000, disetahunkan: true);
        $this->assertSame([116_700_000, 3_835_000, 580_000], [$c['pkp'], $c['pph_terutang'], $c['pph_masa_ini']]);
    }

    public function test_tuan_d_pindah_kerja_dan_tuan_e_keluar_negeri(): void
    {
        $p = $this->pph();
        $d = $p->masaTerakhir('TK/0', 140_000_000, 8, 800_000, 0, 9_800_000);
        $this->assertSame([6_180_000, -3_620_000], [$d['pph_terutang'], $d['pph_masa_ini']]);
        $this->assertSame(-4_395_000, $p->masaTerakhir('TK/0', 90_000_000, 4, 400_000, 0, 6_075_000)['pph_masa_ini']);
        $lanjut = $p->masaTerakhir('TK/0', 90_000_000, 4, 400_000, 0, 6_075_000, false, 135_200_000, 6_180_000);
        $this->assertSame([168_800_000, 13_140_000, 7_065_000], [$lanjut['pkp'], $lanjut['pph_terutang'], $lanjut['pph_masa_ini']]);
        $e = $p->masaTerakhir('TK/0', 140_000_000, 8, 0, 0, 9_800_000, disetahunkan: true);
        $this->assertSame([11_000_000, 1_200_000], [$e['pph_terutang'], $e['pph_masa_ini']]);
    }

    public function test_tuan_f_g_h_p_dan_leaflet_djp(): void
    {
        $p = $this->pph();
        $this->assertSame(3_300_000, $p->bulanan('K/3', 30_000_000));
        $this->assertSame(13_777_062, $p->bulanan('TK/0', 65_605_059));
        $this->assertSame(13_777_062, $p->grossUpBulanan('TK/0', 51_827_997));
        $this->assertSame(34_000, $p->bulanan('K/2', 6_800_000));
        $this->assertSame(12_000_000, $p->bulanan('TK/0', 60_000_000));
        // Leaflet PPh 21 TER DJP: Tuan R, gaji 15 juta, K/0
        $r = $p->masaTerakhir('K/0', 180_000_000, 12, 1_800_000, 0, 11 * $p->bulanan('K/0', 15_000_000));
        $this->assertSame([11_055_000, 1_155_000], [$r['pph_setahun'], $r['pph_masa_ini']]);
    }

    public function test_pegawai_harian_dan_bukan_pegawai(): void
    {
        $p = $this->pph();
        $this->assertSame([2_500, 0, 75_000], [$p->harian(500_000), $p->harian(450_000), $p->harian(3_000_000)]);
        $this->assertSame(250_000, $p->bukanPegawai(10_000_000));
        $this->assertSame(2_000_000, $p->pasal26(10_000_000));
    }

    #[DataProvider('statusPtkp')]
    public function test_gross_up_selalu_menutup_pajak(string $status): void
    {
        $p = $this->pph();
        for ($b = 4_000_000; $b < 1_600_000_000; $b = (int) ($b * 1.037) + 991) {
            $t = $p->grossUpBulanan($status, $b);
            $this->assertEqualsWithDelta($p->bulanan($status, $b + $t), $t, 1, "bruto {$b}");
        }
    }

    public static function statusPtkp(): array
    {
        return [['TK/0'], ['K/1'], ['K/3']];
    }

    public function test_ptkp_dan_status_salah(): void
    {
        $this->assertSame([54_000_000, 58_500_000, 72_000_000], [$this->pph()->ptkp('TK/0'), $this->pph()->ptkp('K/0'), $this->pph()->ptkp('K/3')]);
        $this->expectException(InvalidArgumentException::class);
        $this->pph()->ptkp('K/9');
    }

    public function test_bpjs_plafon_dan_versi_tanggal(): void
    {
        $lama = (new Bpjs(Regulasi::dariBerkas('2026-02-28')))->hitung(20_000_000, ['risiko' => 'rendah']);
        $baru = (new Bpjs(Regulasi::dariBerkas('2026-03-31')))->hitung(20_000_000, ['risiko' => 'rendah']);
        $this->assertSame([105_474, 110_863], [$lama['jp_karyawan'], $baru['jp_karyawan']]);
        $this->assertSame([480_000, 120_000, 740_000, 400_000, 221_726, 108_000, 60_000],
            [$baru['kes_perusahaan'], $baru['kes_karyawan'], $baru['jht_perusahaan'], $baru['jht_karyawan'], $baru['jp_perusahaan'], $baru['jkk'], $baru['jkm']]);
        $rendah = (new Bpjs(Regulasi::dariBerkas('2027-01-31')))->hitung(2_000_000, ['upah_minimum' => 3_000_000, 'usia' => 60, 'tambahan_keluarga' => 2]);
        $this->assertSame([120_000, 90_000, 0], [$rendah['kes_perusahaan'], $rendah['kes_karyawan'], $rendah['jp_karyawan']]);
    }

    public function test_lembur(): void
    {
        $l = new Lembur(Regulasi::dariBerkas('2026-12-01'));
        $this->assertSame([1.5, 5.5, 16.0, 19.0, 27.0], [$l->pengali(1), $l->pengali(3), $l->pengali(8, 'libur_5_hari'), $l->pengali(9, 'libur_5_hari'), $l->pengali(11, 'libur_5_hari')]);
        $this->assertSame([17.0, 13.0, 21.0], [$l->pengali(8, 'libur_6_hari'), $l->pengali(6, 'libur_hari_pendek'), $l->pengali(9, 'libur_6_hari')]);
        $this->assertSame(10_000.0, $l->upahSejam(1_730_000));
        $this->assertSame(30_000.0, $l->upahSejam(3_460_000, 0, 3_460_000)); // 75% x 6.920.000 / 173
        $this->assertSame(95_000, $l->hitung(5, 'hari_kerja', 1_730_000));
    }

    public function test_thr_kompensasi_pkwt(): void
    {
        $h = new HakKaryawan(Regulasi::dariBerkas('2027-03-01'));
        $this->assertSame([0, 500_000, 3_000_000, 6_000_000], [$h->thr(6_000_000, 0), $h->thr(6_000_000, 1), $h->thr(6_000_000, 6), $h->thr(6_000_000, 40)]);
        $this->assertSame([300_000, 9_000_000], [$h->dendaThr(6_000_000), $h->kompensasiPkwt(6_000_000, 18)]);
        $this->assertSame(11, HakKaryawan::bulanPenuh('2026-03-15', '2027-03-10'));
    }

    public function test_pesangon_berganti_sejak_uu_27_2026(): void
    {
        $lama = (new HakKaryawan(Regulasi::dariBerkas('2026-10-27')))->phk('pelanggaran_sp', 6_000_000, 6.33);
        $baru = (new HakKaryawan(Regulasi::dariBerkas('2026-10-28')))->phk('pelanggaran_sp', 6_000_000, 6.33);
        $this->assertSame([21_000_000, 42_000_000, 18_000_000], [$lama['pesangon'], $baru['pesangon'], $baru['upmk']]);
        // Contoh literasihukum.com: tutup permanen, 6 tahun 4 bulan, upah 6 juta
        $t = (new HakKaryawan(Regulasi::dariBerkas('2026-12-11')))->phk('tutup_pemilik', 6_000_000, 6.33);
        $this->assertSame([42_000_000, 27_000_000, 69_000_000, 950_000], [$t['pesangon'], $t['upmk'], $t['total'], $t['pph']]);
        $u = (new HakKaryawan(Regulasi::dariBerkas('2026-12-11')))->phk('mengundurkan_diri', 6_000_000, 2.5, 5);
        $this->assertSame([0, 6_000_000, 1_200_000], [$u['pesangon'], $u['uang_pisah'], $u['uang_cuti']]);
        $this->assertSame([0, 2_500_000, 62_500_000, 87_500_000], array_map(fn ($n) => $this->pph()->pesangon($n), [50_000_000, 100_000_000, 500_000_000, 600_000_000]));
    }

    public function test_rumus_komponen(): void
    {
        $v = ['pokok' => 5_000_000, 'hadir' => 21];
        $this->assertSame(250_000.0, Rumus::hitung('jika(hadir >= 20, pokok * 5%, 0)', $v));
        $this->assertSame(-3.0, Rumus::hitung('-(1 + 2)'));
        $this->assertSame(1050.0, Rumus::hitung('maks(hadir * 50, min(3, 4))', $v));
        foreach (['system("ls")', 'pokok +', '1/0', 'gaji * 2', '(1', '1 2', 'jika(1,2)'] as $buruk) {
            try {
                Rumus::hitung($buruk, $v);
                $this->fail("Rumus {$buruk} seharusnya ditolak");
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }
}
