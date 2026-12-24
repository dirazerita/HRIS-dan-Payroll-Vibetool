<?php

namespace App\Layanan;

use App\Models\Karyawan;
use App\Modul\Kolom;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Reader\Csv;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Baca dan tulis Excel atau CSV. */
class TabelBerkas
{
    /** @param array<string,array<int,array>> $lembar */
    public static function unduh(string $nama, array $lembar, string $bentuk = 'xlsx'): StreamedResponse
    {
        $berkas = Str::slug($nama).'-'.now()->format('Ymd').'.'.$bentuk;
        if ($bentuk === 'csv') {
            return response()->streamDownload(function () use ($lembar) {
                $f = fopen('php://output', 'w');
                fwrite($f, "\xEF\xBB\xBF");
                foreach (reset($lembar) as $b) {
                    fputcsv($f, array_map(self::amankan(...), $b), ',', '"', '');
                }
                fclose($f);
            }, $berkas, ['Content-Type' => 'text/csv; charset=UTF-8']);
        }

        return response()->streamDownload(function () use ($lembar) {
            $s = new Spreadsheet;
            $s->removeSheetByIndex(0);
            foreach ($lembar as $judul => $isi) {
                $w = $s->createSheet();
                $w->setTitle(mb_substr(preg_replace('~[\\\\/*?:\[\]]~', ' ', $judul), 0, 31));
                foreach (array_values($isi) as $i => $b) {
                    foreach (array_values($b) as $j => $v) {
                        $sel = $w->getCell([$j + 1, $i + 1]);
                        is_int($v) || is_float($v) ? $sel->setValueExplicit($v, DataType::TYPE_NUMERIC) : $sel->setValueExplicit((string) $v, DataType::TYPE_STRING);
                    }
                }
                $w->getStyle('1:1')->getFont()->setBold(true);
                $w->freezePane('A2');
                foreach (range(1, count(reset($isi) ?: [1])) as $c) {
                    $w->getColumnDimensionByColumn($c)->setAutoSize(true);
                }
            }
            (new Xlsx($s))->save('php://output');
            $s->disconnectWorksheets();
        }, $berkas, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    /** Teks yang diawali tanda rumus diberi petik supaya tidak dijalankan Excel. */
    public static function amankan(mixed $v): mixed
    {
        return is_string($v) && $v !== '' && str_contains("=+-@\t\r", $v[0]) && ! is_numeric($v) ? "'".$v : $v;
    }

    public static function baca(string $jalur, string $ekstensi): array
    {
        try {
            $baca = in_array(strtolower($ekstensi), ['csv', 'txt'], true) ? IOFactory::createReader('Csv') : IOFactory::createReaderForFile($jalur);
            if ($baca instanceof Csv) {
                $contoh = (string) file_get_contents($jalur, false, null, 0, 4000);
                $baca->setDelimiter(substr_count($contoh, "\t") > 3 ? "\t" : (substr_count($contoh, ';') > substr_count($contoh, ',') ? ';' : ','));
            }
            $baca->setReadDataOnly(true);

            return $baca->load($jalur)->getSheet(0)->toArray(null, true, false, false);
        } catch (\Throwable) {
            throw ValidationException::withMessages(['berkas_impor' => 'Berkas tidak bisa dibaca. Simpan ulang sebagai .xlsx atau .csv.']);
        }
    }

    public static function nilaiImpor(Kolom $k, mixed $v): mixed
    {
        if ($v === null || (is_string($v) && trim($v) === '')) {
            return $k->tipe === 'ya' ? false : null;
        }
        $t = trim((string) $v);
        $gagal = fn (string $p) => throw ValidationException::withMessages([$k->nama => "{$k->label}: {$p}"]);

        return match ($k->tipe) {
            'tanggal', 'waktu' => is_numeric($v) && $v > 20000 && $v < 80000 ? Date::excelToDateTimeObject($v)->format($k->tipe === 'tanggal' ? 'Y-m-d' : 'Y-m-d H:i') : (rescue(fn () => self::tanggal($t, $k->tipe === 'waktu'), null, false) ?? $gagal("tanggal \"{$t}\" tidak dikenali")),
            'jam' => is_numeric($v) && $v < 1 ? Date::excelToDateTimeObject($v)->format('H:i') : (preg_match('/^(\d{1,2})[:.](\d{2})/', $t, $m) ? sprintf('%02d:%02d', $m[1], $m[2]) : $gagal("jam \"{$t}\" tidak dikenali")),
            'uang', 'angka' => is_numeric($v) ? (int) round($v) : (int) preg_replace('/\D/', '', $t),
            'desimal', 'koordinat' => (float) str_replace(',', '.', $t),
            'ya' => in_array(mb_strtolower($t), ['ya', 'y', '1', 'true', 'yes'], true),
            'pilih' => self::pilihan($k, $t) ?? $gagal("\"{$t}\" bukan pilihan yang ada"),
            'relasi' => self::relasi($k, $t) ?? $gagal("\"{$t}\" tidak ditemukan"),
            default => $t,
        };
    }

    private static function tanggal(string $t, bool $jam): string
    {
        $c = preg_match('~^(\d{1,2})[/\-.](\d{1,2})[/\-.](\d{4})(.*)$~', $t, $m) ? Carbon::parse("{$m[3]}-{$m[2]}-{$m[1]}{$m[4]}") : Carbon::parse($t);

        return $c->format($jam ? 'Y-m-d H:i' : 'Y-m-d');
    }

    private static function pilihan(Kolom $k, string $t): ?string
    {
        foreach ($k->pilihan as $a => $b) {
            if (mb_strtolower((string) $a) === mb_strtolower($t) || mb_strtolower($b) === mb_strtolower($t)) {
                return (string) $a;
            }
        }

        return null;
    }

    private static function relasi(Kolom $k, string $t): ?int
    {
        $kelas = $k->kelasRelasi();
        if ($kelas === Karyawan::class) {
            return Karyawan::where('nik_karyawan', $t)->value('id') ?? Karyawan::where('nama', $t)->value('id');
        }

        return $kelas::where($k->kolomLabel(), $t)->value('id');
    }
}
