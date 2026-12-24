<?php

namespace App\Penggajian;

class Lembur
{
    public function __construct(private Regulasi $aturan) {}

    /** Upah sejam. Bila ada tunjangan tidak tetap, dasar paling sedikit 75% dari seluruh upah. */
    public function upahSejam(int $pokok, int $tunjanganTetap = 0, int $tunjanganTidakTetap = 0): float
    {
        $r = $this->aturan->ambil('lembur');
        $dasar = $pokok + $tunjanganTetap;
        if ($tunjanganTidakTetap > 0) {
            $dasar = max($dasar, ($dasar + $tunjanganTidakTetap) * $r['dasar_min_persen'] / 100);
        }

        return $dasar / $r['pembagi'];
    }

    /** @param string $jenis hari_kerja | libur_5_hari | libur_6_hari | libur_hari_pendek */
    public function pengali(float $jam, string $jenis = 'hari_kerja'): float
    {
        $total = 0;
        $bawah = 0;
        foreach ($this->aturan->ambil('lembur')[$jenis] as [$atas, $kali]) {
            if ($jam <= $bawah) {
                break;
            }
            $total += (min($jam, $atas ?? $jam) - $bawah) * $kali;
            $bawah = $atas ?? $jam;
        }

        return round($total, 4);
    }

    public function hitung(float $jam, string $jenis, int $pokok, int $tunjanganTetap = 0, int $tunjanganTidakTetap = 0): int
    {
        return (int) round($this->pengali($jam, $jenis) * $this->upahSejam($pokok, $tunjanganTetap, $tunjanganTidakTetap));
    }
}
