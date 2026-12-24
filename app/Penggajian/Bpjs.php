<?php

namespace App\Penggajian;

/** Iuran BPJS Kesehatan dan Ketenagakerjaan. Dasar: upah pokok + tunjangan tetap. */
class Bpjs
{
    public function __construct(private Regulasi $aturan) {}

    /** @param array{kesehatan?:bool,jht?:bool,jp?:bool,jkk?:bool,jkm?:bool,tambahan_keluarga?:int,usia?:int|null,risiko?:string,upah_minimum?:int} $opsi */
    public function hitung(int $upah, array $opsi = []): array
    {
        $kes = $this->aturan->ambil('bpjs_kesehatan');
        $tk = $this->aturan->ambil('bpjs_tk');
        $aktif = fn ($k) => $opsi[$k] ?? true;
        $p = fn (int $dasar, float $tarif) => (int) round($dasar * $tarif / 100);

        $dasarKes = min(max($upah, $opsi['upah_minimum'] ?? 0), $kes['plafon']);
        $dasarJp = min($upah, $tk['jp_plafon']);
        $jp = $aktif('jp') && (($opsi['usia'] ?? null) === null || $opsi['usia'] < $tk['jp_usia_maks']);

        return [
            'dasar_kesehatan' => $aktif('kesehatan') ? $dasarKes : 0,
            'dasar_jp' => $jp ? $dasarJp : 0,
            'kes_perusahaan' => $aktif('kesehatan') ? $p($dasarKes, $kes['perusahaan']) : 0,
            'kes_karyawan' => $aktif('kesehatan') ? $p($dasarKes, $kes['karyawan'] + $kes['tambahan_keluarga'] * ($opsi['tambahan_keluarga'] ?? 0)) : 0,
            'jht_perusahaan' => $aktif('jht') ? $p($upah, $tk['jht_perusahaan']) : 0,
            'jht_karyawan' => $aktif('jht') ? $p($upah, $tk['jht_karyawan']) : 0,
            'jp_perusahaan' => $jp ? $p($dasarJp, $tk['jp_perusahaan']) : 0,
            'jp_karyawan' => $jp ? $p($dasarJp, $tk['jp_karyawan']) : 0,
            'jkk' => $aktif('jkk') ? $p($upah, $tk['jkk'][$opsi['risiko'] ?? 'sangat_rendah']) : 0,
            'jkm' => $aktif('jkm') ? $p($upah, $tk['jkm']) : 0,
        ];
    }
}
