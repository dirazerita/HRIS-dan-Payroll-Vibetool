<?php

namespace App\Penggajian;

use InvalidArgumentException;

/**
 * Penghitung rumus komponen gaji, tanpa eval().
 * Mendukung + - * / ( ), perbandingan, dan fungsi jika, min, maks, bulat, bawah, atas.
 * Contoh: jika(hadir >= 20, pokok * 0.05, 0)
 */
class Rumus
{
    private array $token = [];

    private int $i = 0;

    public function __construct(private array $variabel) {}

    public static function hitung(string $rumus, array $variabel = []): float
    {
        $r = new self($variabel);

        return $r->jalankan($rumus);
    }

    private function jalankan(string $rumus): float
    {
        if (strlen($rumus) > 500) {
            throw new InvalidArgumentException('Rumus terlalu panjang (maksimal 500 huruf).');
        }
        if (! preg_match_all('~\s*(?:(\d+(?:\.\d+)?)|([a-z_][a-z0-9_]*)|(>=|<=|<>|[-+*/(),<>=%]))~iA', $rumus, $m, PREG_SET_ORDER) || trim($rumus) === ''
            || strlen(trim($rumus)) !== strlen(trim(implode('', array_column($m, 0))))) {
            throw new InvalidArgumentException('Rumus tidak bisa dibaca. Gunakan angka, nama variabel, + - * / ( ), dan titik untuk desimal.');
        }
        foreach ($m as $t) {
            $this->token[] = isset($t[3]) ? ['o', $t[3]] : (isset($t[2]) ? ['n', strtolower($t[2])] : ['a', (float) $t[1]]);
        }
        $hasil = $this->banding();
        if ($this->i < count($this->token)) {
            throw new InvalidArgumentException('Rumus tidak lengkap di dekat "'.$this->token[$this->i][1].'".');
        }

        return $hasil;
    }

    private function lihat(): ?string
    {
        return ($this->token[$this->i][0] ?? null) === 'o' ? $this->token[$this->i][1] : null;
    }

    private function harus(string $o): void
    {
        if ($this->lihat() !== $o) {
            throw new InvalidArgumentException("Rumus kurang tanda \"{$o}\".");
        }
        $this->i++;
    }

    private function banding(): float
    {
        $a = $this->jumlah();
        while (in_array($o = $this->lihat(), ['>', '<', '>=', '<=', '=', '<>'], true)) {
            $this->i++;
            $b = $this->jumlah();
            $a = (float) match ($o) {
                '>' => $a > $b, '<' => $a < $b, '>=' => $a >= $b, '<=' => $a <= $b, '=' => abs($a - $b) < 1e-9, '<>' => abs($a - $b) >= 1e-9
            };
        }

        return $a;
    }

    private function jumlah(): float
    {
        $a = $this->kali();
        while (in_array($o = $this->lihat(), ['+', '-'], true)) {
            $this->i++;
            $b = $this->kali();
            $a = $o === '+' ? $a + $b : $a - $b;
        }

        return $a;
    }

    private function kali(): float
    {
        $a = $this->satuan();
        while (in_array($o = $this->lihat(), ['*', '/', '%'], true)) {
            $this->i++;
            if ($o === '%') {
                $a /= 100;

                continue;
            }
            $b = $this->satuan();
            if ($o === '/' && $b == 0.0) {
                throw new InvalidArgumentException('Rumus membagi dengan nol.');
            }
            $a = $o === '*' ? $a * $b : $a / $b;
        }

        return $a;
    }

    private function satuan(): float
    {
        $t = $this->token[$this->i] ?? throw new InvalidArgumentException('Rumus terpotong.');
        $this->i++;
        if ($t[0] === 'a') {
            return $t[1];
        }
        if ($t === ['o', '-']) {
            return -$this->satuan();
        }
        if ($t === ['o', '(']) {
            $v = $this->banding();
            $this->harus(')');

            return $v;
        }
        if ($t[0] === 'n') {
            return $this->lihat() === '(' ? $this->fungsi($t[1]) : (float) ($this->variabel[$t[1]] ?? throw new InvalidArgumentException("Variabel \"{$t[1]}\" tidak dikenal."));
        }
        throw new InvalidArgumentException("Tanda \"{$t[1]}\" tidak pada tempatnya.");
    }

    private function fungsi(string $nama): float
    {
        $this->harus('(');
        $arg = [$this->banding()];
        while ($this->lihat() === ',') {
            $this->i++;
            $arg[] = $this->banding();
        }
        $this->harus(')');

        return (float) match (true) {
            $nama === 'jika' && count($arg) === 3 => $arg[0] != 0.0 ? $arg[1] : $arg[2],
            $nama === 'min' => min($arg),
            $nama === 'maks' => max($arg),
            $nama === 'bulat' => round($arg[0], (int) ($arg[1] ?? 0)),
            $nama === 'bawah' => floor($arg[0]),
            $nama === 'atas' => ceil($arg[0]),
            default => throw new InvalidArgumentException("Fungsi \"{$nama}\" tidak dikenal atau jumlah isinya salah."),
        };
    }
}
