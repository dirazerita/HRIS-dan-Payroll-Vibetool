<?php

namespace App\Penggajian;

use InvalidArgumentException;

/** Hitungan PPh Pasal 21/26. Semua nilai dalam rupiah penuh. */
class Pph21
{
    public function __construct(private Regulasi $aturan) {}

    public function ptkp(string $status): int
    {
        [$kawin, $tanggungan] = $this->uraiStatus($status);
        $p = $this->aturan->ambil('ptkp');

        return $p['diri'] + ($kawin ? $p['kawin'] : 0) + min($tanggungan, $p['maks_tanggungan']) * $p['tanggungan'];
    }

    public function kategoriTer(string $status): string
    {
        $this->uraiStatus($status);

        return $this->aturan->ambil('ter')['kategori'][$status];
    }

    /** Tarif efektif bulanan dalam persen. */
    public function tarifTer(string $status, int $bruto): float
    {
        return $this->cariTarif($this->aturan->ambil('ter')[$this->kategoriTer($status)], $bruto);
    }

    /** Masa pajak selain masa pajak terakhir: TER x bruto. */
    public function bulanan(string $status, int $bruto): int
    {
        return $this->persen($bruto, $this->tarifTer($status, $bruto));
    }

    public function progresif(int $pkp, string $kode = 'pasal17'): int
    {
        $pajak = 0;
        $bawah = 0;
        foreach ($this->aturan->ambil($kode)['lapisan'] as [$atas, $tarif]) {
            if ($pkp <= $bawah) {
                break;
            }
            $pajak += (min($pkp, $atas ?? $pkp) - $bawah) * $tarif / 100;
            $bawah = $atas ?? $pkp;
        }

        return (int) floor(round($pajak, 4));
    }

    public function biayaJabatan(int $bruto, int $bulan): int
    {
        $p = $this->aturan->ambil('pph21');

        return min($this->persen($bruto, $p['biaya_jabatan_persen']), $p['biaya_jabatan_maks_bulan'] * $bulan);
    }

    /**
     * Masa pajak terakhir (Desember atau bulan berhenti).
     *
     * @param  int  $bruto  bruto setahun atau sebagian tahun pada pemberi kerja ini
     * @param  int  $bulan  jumlah bulan bekerja pada pemberi kerja ini dalam tahun itu
     * @param  bool  $disetahunkan  kewajiban pajak subjektif mulai atau berakhir di tengah tahun
     * @param  int  $netoSebelumnya  neto dari pemberi kerja lama, sesuai bukti potongnya
     */
    public function masaTerakhir(string $status, int $bruto, int $bulan, int $iuranPensiun = 0, int $zakat = 0, int $sudahDipotong = 0,
        bool $disetahunkan = false, int $netoSebelumnya = 0, int $pphSebelumnya = 0): array
    {
        if ($bulan < 1 || $bulan > 12) {
            throw new InvalidArgumentException('Jumlah bulan bekerja harus 1 sampai 12.');
        }
        $biayaJabatan = $this->biayaJabatan($bruto, $bulan);
        $neto = max(0, $bruto - $biayaJabatan - $iuranPensiun - $zakat);
        $netoHitung = $neto + $netoSebelumnya;
        $netoSetahun = $disetahunkan ? (int) floor($netoHitung * 12 / $bulan) : $netoHitung;
        $ptkp = $this->ptkp($status);
        $pkp = intdiv(max(0, $netoSetahun - $ptkp), 1000) * 1000;
        $setahun = $this->progresif($pkp);
        $terutang = ($disetahunkan ? (int) floor($setahun * $bulan / 12) : $setahun) - $pphSebelumnya;

        return ['bruto' => $bruto, 'biaya_jabatan' => $biayaJabatan, 'iuran_pensiun' => $iuranPensiun, 'zakat' => $zakat, 'neto' => $neto, 'neto_sebelumnya' => $netoSebelumnya,
            'neto_setahun' => $netoSetahun, 'ptkp' => $ptkp, 'pkp' => $pkp, 'pph_setahun' => $setahun, 'pph_sebelumnya' => $pphSebelumnya, 'pph_terutang' => $terutang,
            'sudah_dipotong' => $sudahDipotong, 'pph_masa_ini' => $terutang - $sudahDipotong];
    }

    /** Tunjangan pajak supaya PPh bulanan persis tertutup (gross-up). */
    public function grossUpBulanan(string $status, int $bruto): int
    {
        $bawah = 0;
        foreach ($this->aturan->ambil('ter')[$this->kategoriTer($status)] as [$atas, $tarif]) {
            $total = $bruto / (1 - $tarif / 100);
            if ($total > $bawah && ($atas === null || $total <= $atas)) {
                return $this->rapikan(fn ($t) => $this->bulanan($status, $bruto + $t), (int) floor($total - $bruto));
            }
            $bawah = $atas;
        }

        return 0;
    }

    /** Titik tetap t = f(t). Dipakai juga untuk gross-up masa pajak terakhir. */
    public function rapikan(callable $pajak, int $awal = 0): int
    {
        $t = max(0, $awal);
        for ($i = 0; $i < 200; $i++) {
            $baru = max(0, $pajak($t));
            if (abs($baru - $t) <= 1) {
                return $baru;
            }
            $t = $baru;
        }

        return $t;
    }

    /** Pegawai tidak tetap yang tidak dibayar bulanan, per hari kerja. */
    public function harian(int $brutoSehari): int
    {
        $p = $this->aturan->ambil('pph21');
        if ($brutoSehari <= $p['harian_batas']) {
            return $this->persen($brutoSehari, $this->cariTarif($this->aturan->ambil('ter_harian')['lapisan'], $brutoSehari));
        }

        return $this->progresif((int) floor($brutoSehari * $p['bukan_pegawai_dpp_persen'] / 100));
    }

    public function bukanPegawai(int $bruto): int
    {
        return $this->progresif((int) floor($bruto * $this->aturan->ambil('pph21')['bukan_pegawai_dpp_persen'] / 100));
    }

    public function pasal26(int $bruto): int
    {
        return $this->persen($bruto, $this->aturan->ambil('pph21')['pph26_persen']);
    }

    public function pesangon(int $jumlah): int
    {
        return $this->progresif($jumlah, 'pph_pesangon');
    }

    private function persen(int $dasar, float $tarif): int
    {
        return (int) floor(round($dasar * $tarif / 100, 4));
    }

    private function cariTarif(array $lapisan, int $nilai): float
    {
        foreach ($lapisan as [$atas, $tarif]) {
            if ($atas === null || $nilai <= $atas) {
                return (float) $tarif;
            }
        }

        return (float) end($lapisan)[1];
    }

    private function uraiStatus(string $status): array
    {
        if (! preg_match('~^(TK|K)/([0-3])$~', $status, $m)) {
            throw new InvalidArgumentException("Status PTKP \"{$status}\" tidak dikenal. Gunakan TK/0 sampai TK/3 atau K/0 sampai K/3.");
        }

        return [$m[1] === 'K', (int) $m[2]];
    }
}
