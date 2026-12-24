<?php

use Illuminate\Support\Carbon;

if (! function_exists('rp')) {
    function rp(int|float|null $n, bool $awalan = true): string
    {
        $n = (float) $n;

        return ($n < 0 ? '-' : '').($awalan ? 'Rp' : '').number_format(abs($n), 0, ',', '.');
    }

    function angka(int|float|null $n, int $maks = 2): string
    {
        $s = number_format((float) $n, $maks, ',', '.');

        return $maks ? rtrim(rtrim($s, '0'), ',') : $s;
    }

    function tgl(mixed $d, string $bentuk = 'D MMM YYYY'): string
    {
        return $d ? Carbon::parse($d)->locale(app()->getLocale())->isoFormat($bentuk) : '';
    }

    function tgl_jam(mixed $d): string
    {
        return tgl($d, 'D MMM YYYY HH.mm');
    }

    function jam(mixed $d): string
    {
        return $d ? Carbon::parse($d)->format('H.i') : '';
    }

    function durasi(int $menit): string
    {
        return intdiv($menit, 60).' j '.($menit % 60).' m';
    }

    /** Ringkas untuk kartu: 1,2 M / 350 jt */
    function rp_ringkas(int|float $n): string
    {
        return match (true) {
            abs($n) >= 1e9 => 'Rp'.angka($n / 1e9, 2).' M',
            abs($n) >= 1e6 => 'Rp'.angka($n / 1e6, 1).' jt',
            default => rp($n),
        };
    }

    function inisial(?string $nama): string
    {
        $p = preg_split('/\s+/', trim((string) $nama));

        return mb_strtoupper(mb_substr($p[0] ?? '', 0, 1).(count($p) > 1 ? mb_substr(end($p), 0, 1) : ''));
    }
}
