<?php

namespace App\Penggajian;

use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use InvalidArgumentException;

/** THR, kompensasi PKWT, dan hak saat PHK. */
class HakKaryawan
{
    public function __construct(private Regulasi $aturan) {}

    public static function bulanPenuh(CarbonInterface|string $masuk, CarbonInterface|string $sampai): int
    {
        return max(0, (int) floor(Carbon::parse($masuk)->startOfDay()->diffInMonths(Carbon::parse($sampai)->startOfDay())));
    }

    public function thr(int $upahSebulan, int $bulanKerja): int
    {
        $r = $this->aturan->ambil('thr');
        if ($bulanKerja < $r['min_bulan']) {
            return 0;
        }

        return $bulanKerja >= $r['bulan_penuh'] ? $upahSebulan : (int) round($upahSebulan * $bulanKerja / $r['bulan_penuh']);
    }

    public function dendaThr(int $thr): int
    {
        return (int) round($thr * $this->aturan->ambil('thr', 'denda_persen') / 100);
    }

    /** PP 35/2021 Pasal 16: masa kerja / 12 x upah sebulan, sejak satu bulan bekerja. */
    public function kompensasiPkwt(int $upahSebulan, int $bulanKerja): int
    {
        return $bulanKerja < 1 ? 0 : (int) round($upahSebulan * $bulanKerja / 12);
    }

    public function daftarAlasan(): array
    {
        return array_map(fn ($a) => $a[0], $this->aturan->ambil('pesangon', 'alasan'));
    }

    /** @param int $upah upah pokok + tunjangan tetap */
    public function phk(string $alasan, int $upah, float $tahunKerja, int $sisaCuti = 0, int $hariKerjaSebulan = 25, int $ongkosPulang = 0, int $lain = 0, int $uangPisah = 0): array
    {
        $r = $this->aturan->ambil('pesangon');
        [$nama, $kaliUp, $kaliUpmk, $pisah] = $r['alasan'][$alasan] ?? throw new InvalidArgumentException('Alasan PHK tidak ada pada aturan yang berlaku di tanggal itu.');

        $bulanUp = $r['up'][min((int) floor($tahunKerja), count($r['up']) - 1)];
        $bulanUpmk = 0;
        foreach ($r['upmk'] as [$tahun, $bulan]) {
            if ($tahunKerja >= $tahun) {
                $bulanUpmk = $bulan;
            }
        }
        $up = (int) round($bulanUp * $upah * $kaliUp);
        $upmk = (int) round($bulanUpmk * $upah * $kaliUpmk);
        $cuti = (int) round($upah / max(1, $hariKerjaSebulan) * $sisaCuti);
        $uangPisah = $pisah ? max($uangPisah, $upah * $r['uang_pisah_min']) : 0;
        $kena = $up + $upmk + $cuti + $ongkosPulang + $lain + $uangPisah;
        $pph = (new Pph21($this->aturan))->pesangon($kena);

        return ['alasan' => $nama, 'dasar_hukum' => $this->aturan->sumber('pesangon'), 'bulan_up' => $bulanUp, 'kali_up' => $kaliUp, 'pesangon' => $up, 'bulan_upmk' => $bulanUpmk, 'kali_upmk' => $kaliUpmk,
            'upmk' => $upmk, 'uang_cuti' => $cuti, 'ongkos_pulang' => $ongkosPulang, 'lain' => $lain, 'uang_pisah' => $uangPisah, 'total' => $kena, 'pph' => $pph, 'bersih' => $kena - $pph];
    }
}
