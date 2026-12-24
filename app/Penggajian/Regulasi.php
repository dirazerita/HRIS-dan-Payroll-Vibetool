<?php

namespace App\Penggajian;

use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/** Kumpulan angka aturan yang berlaku pada satu tanggal. */
class Regulasi
{
    /** @var array<int, array>|null */
    private static ?array $baris = null;

    private array $terpilih = [];

    private function __construct(private string $tanggal, private array $sumber) {}

    public static function pada(CarbonInterface|string $tanggal): self
    {
        self::$baris ??= DB::table('regulasi')->orderBy('berlaku')->get()
            ->map(fn ($r) => ['kode' => $r->kode, 'nama' => $r->nama, 'berlaku' => substr($r->berlaku, 0, 10), 'sampai' => $r->sampai ? substr($r->sampai, 0, 10) : null, 'sumber' => $r->sumber, 'nilai' => json_decode($r->nilai, true)])->all();

        return new self(Carbon::parse($tanggal)->toDateString(), self::$baris);
    }

    /** Dipakai uji hitungan murni tanpa basis data. */
    public static function dariBerkas(string $tanggal): self
    {
        return new self($tanggal, require base_path('database/data/regulasi.php'));
    }

    public static function segarkan(): void
    {
        self::$baris = null;
    }

    public function tanggal(): string
    {
        return $this->tanggal;
    }

    public function ada(string $kode): bool
    {
        return $this->cari($kode) !== null;
    }

    public function ambil(string $kode, ?string $kunci = null, mixed $bawaan = null): mixed
    {
        $r = $this->cari($kode) ?? throw new RuntimeException("Aturan \"{$kode}\" belum ada untuk tanggal {$this->tanggal}. Isi di menu Aturan & tarif.");

        return $kunci === null ? $r['nilai'] : data_get($r['nilai'], $kunci, $bawaan);
    }

    public function sumber(string $kode): string
    {
        return $this->cari($kode)['sumber'] ?? '';
    }

    private function cari(string $kode): ?array
    {
        if (array_key_exists($kode, $this->terpilih)) {
            return $this->terpilih[$kode];
        }
        $hasil = null;
        foreach ($this->sumber as $r) {
            if ($r['kode'] === $kode && $r['berlaku'] <= $this->tanggal && (empty($r['sampai']) || $r['sampai'] >= $this->tanggal)
                && ($hasil === null || $r['berlaku'] >= $hasil['berlaku'])) {
                $hasil = $r;
            }
        }

        return $this->terpilih[$kode] = $hasil;
    }
}
