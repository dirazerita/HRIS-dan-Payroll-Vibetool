<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Tests\TestCase;

/** Menelusuri setiap tautan yang terlihat oleh tiap peran. Tautan yang tampil harus bisa dibuka. */
class SemuaHalamanTest extends TestCase
{
    use RefreshDatabase;

    public static function peran(): array
    {
        return ['pemilik' => ['pemilik', 230], 'hr' => ['hr', 200], 'keuangan' => ['keuangan', 60], 'atasan' => ['atasan', 60], 'karyawan' => ['karyawan', 40]];
    }

    #[DataProvider('peran')]
    public function test_semua_tautan_bisa_dibuka(string $akun, int $minimal): void
    {
        $antre = ['/' => 'awal', '/saya' => 'awal', '/karier' => 'awal', '/lapor' => 'awal'];
        $pola = [];
        $gagal = [];
        while ($antre && count($pola) < 2500) {
            $t = array_key_first($antre);
            $dari = $antre[$t];
            unset($antre[$t]);
            // Satu contoh cukup untuk alamat yang hanya berbeda nomor atau tanggalnya.
            $p = preg_replace(['~\d{4}-\d\d(-\d\d)?~', '~\d+~', '~([?&]cari=)[^&]*~'], ['T', 'N', '$1'], $t);
            if (isset($pola[$p])) {
                continue;
            }
            $pola[$p] = true;
            $r = $this->sebagai($akun)->get($t);
            $kode = $r->getStatusCode();
            if ($kode >= 400) {
                $gagal[] = "$kode $t (dari $dari) ".mb_substr((string) ($r->exception?->getMessage()), 0, 220);

                continue;
            }
            if ($kode >= 300 || ! str_contains((string) $r->headers->get('content-type'), 'html')) {
                continue;
            }
            $isi = $r->baseResponse instanceof StreamedResponse ? '' : (string) $r->getContent();
            foreach (self::formulirMati($isi) as $f) {
                $gagal[] = "formulir $f di $t tidak punya tujuan";
            }
            preg_match_all('~<a[^>]+href="([^"#]*)~', $isi, $m);
            foreach ($m[1] as $h) {
                $h = html_entity_decode($h);
                $h = str_starts_with($h, url('/')) ? (substr($h, strlen(url('/'))) ?: '/') : $h;
                if (str_starts_with($h, '?')) {
                    $h = strtok($t, '?').$h;
                }
                if (str_starts_with($h, '/') && ! str_starts_with($h, '//') && ! isset($antre[$h])) {
                    $antre[$h] = $t;
                }
            }
        }
        fwrite(STDERR, "\n$akun: ".count($pola)." halaman\n");
        $this->assertSame([], $gagal, count($gagal).' halaman gagal dari '.count($pola)."\n".implode("\n", $gagal));
        $this->assertGreaterThanOrEqual($minimal, count($pola), 'Terlalu sedikit halaman yang tertelusuri.');
    }

    /** Setiap formulir harus dikirim ke alamat yang benar-benar menerimanya. */
    private static function formulirMati(string $html): array
    {
        $h = [];
        preg_match_all('~<form\b([^>]*)>(.*?)</form>~s', $html, $m, PREG_SET_ORDER);
        foreach ($m as [, $atr, $isi]) {
            $cara = preg_match('~method="(\w+)"~i', $atr, $c) ? strtoupper($c[1]) : 'GET';
            if (preg_match('~name="_method" value="(\w+)"~', $isi, $c)) {
                $cara = strtoupper($c[1]);
            }
            if (! preg_match('~(?<![:\w])action="([^"]*)"~', $atr, $c)) {
                continue;
            }
            try {
                app('router')->getRoutes()->match(Request::create(html_entity_decode($c[1]) ?: '/', $cara));
            } catch (\Throwable $e) {
                $h[] = "$cara {$c[1]}";
            }
        }

        return $h;
    }
}
