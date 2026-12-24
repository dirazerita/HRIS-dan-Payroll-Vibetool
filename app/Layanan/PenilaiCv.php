<?php

namespace App\Layanan;

use App\Models\Lamaran;

/** Skor awal pelamar dari kata kunci, pengalaman, dan pendidikan. Terbuka cara hitungnya, bukan keputusan akhir. */
class PenilaiCv
{
    private const JENJANG = ['sma' => 1, 'smk' => 1, 'd3' => 2, 'd4' => 3, 's1' => 3, 'sarjana' => 3, 's2' => 4, 'magister' => 4, 's3' => 5];

    public static function nilai(Lamaran $l): void
    {
        $l->loadMissing('lowongan', 'pelamar');
        $p = $l->pelamar;
        $isi = mb_strtolower(implode(' ', [$p->keahlian, $p->ringkasan, $p->teks_cv, $p->pendidikan]));
        $kunci = array_values(array_unique(array_filter(array_map(fn ($x) => mb_strtolower(trim($x)), preg_split('/[\r\n,]+/', (string) $l->lowongan->kata_kunci)))));
        $kena = array_values(array_filter($kunci, fn ($k) => preg_match('/(?<![\p{L}\p{N}])'.preg_quote($k, '/').'(?![\p{L}\p{N}])/u', $isi)));
        $bagian = $kunci ? ['kata_kunci' => round(count($kena) / count($kunci) * 70, 1)] : [];
        $syarat = mb_strtolower((string) $l->lowongan->syarat);
        $minta = preg_match('/(\d{1,2})\s*(?:\+\s*)?tahun/', $syarat, $m) ? (int) $m[1] : null;
        if ($minta) {
            $bagian['pengalaman'] = round(min(1, $p->pengalaman_tahun / $minta) * 20, 1);
        }
        $jenjang = fn (string $t) => max([0, ...array_map(fn ($k, $v) => preg_match("/\\b{$k}\\b/", $t) ? $v : 0, array_keys(self::JENJANG), self::JENJANG)]);
        $butuh = min(array_filter([...array_map(fn ($k, $v) => preg_match("/\\b{$k}\\b/", $syarat) ? $v : null, array_keys(self::JENJANG), self::JENJANG), 9]));
        if ($butuh < 9) {
            $bagian['pendidikan'] = $jenjang(mb_strtolower((string) $p->pendidikan)) >= $butuh ? 10 : 0;
        }
        $penuh = ($kunci ? 70 : 0) + ($minta ? 20 : 0) + ($butuh < 9 ? 10 : 0);
        $l->update(['skor' => $penuh ? round(array_sum($bagian) / $penuh * 100, 1) : null, 'skor_rincian' => ['cocok' => $kena, 'tidak_ada' => array_values(array_diff($kunci, $kena)), 'bagian' => $bagian]]);
    }

    /** Teks dari PDF sederhana. PDF hasil pindaian tidak punya teks, jadi hasilnya kosong. */
    public static function bacaPdf(string $jalur): string
    {
        $isi = (string) @file_get_contents($jalur);
        if (! str_starts_with($isi, '%PDF')) {
            return '';
        }
        $teks = '';
        preg_match_all('/stream\r?\n(.*?)\r?\nendstream/s', $isi, $m);
        foreach (array_slice($m[1], 0, 300) as $s) {
            $u = @gzuncompress($s, 5_000_000) ?: @gzinflate($s, 5_000_000) ?: (str_contains($s, 'Tj') ? $s : '');
            if (! str_contains($u, 'Tj') && ! str_contains($u, 'TJ')) {
                continue;
            }
            preg_match_all('/\[(.*?)\]\s*TJ|\(((?:\\\\.|[^\\\\)])*)\)\s*Tj|(T\*|Td|TD|ET)/s', $u, $t, PREG_SET_ORDER);
            foreach ($t as $x) {
                if (! empty($x[3])) {
                    $teks .= ' ';
                } elseif (($x[2] ?? '') !== '') {
                    $teks .= stripcslashes($x[2]);
                } elseif (($x[1] ?? '') !== '') {
                    preg_match_all('/\(((?:\\\\.|[^\\\\)])*)\)|(-?\d+(?:\.\d+)?)/', $x[1], $y, PREG_SET_ORDER);
                    foreach ($y as $z) {
                        $teks .= isset($z[2]) ? ((float) $z[2] < -200 ? ' ' : '') : stripcslashes($z[1]);
                    }
                }
            }
        }
        $teks = mb_convert_encoding($teks, 'UTF-8', 'UTF-8, ISO-8859-1');

        return trim(mb_substr(preg_replace('/[^\P{C}\n]+|\s+/u', ' ', $teks), 0, 60000));
    }
}
