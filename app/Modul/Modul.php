<?php

namespace App\Modul;

use App\Dukungan\Lingkup;
use App\Models\Dasar;
use App\Models\KolomKustom;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

/**
 * Satu halaman data yang dibangun dari definisi: daftar, saringan, formulir, impor, ekspor.
 * Definisinya ada di app/Modul/definisi.
 */
class Modul
{
    private static ?array $semua = null;

    /** @var array<string,Kolom> */
    public array $kolom = [];

    public string $judul;

    public string $satuan;

    public string $izin;

    public string $grup;

    public string $model;

    public array $daftar;

    public array $cari;

    public array $saring;

    public string $urut;

    public string $bantuan;

    public array $aksi;

    public bool $bolehTambah;

    public bool $bolehHapus;

    public array $dengan;

    /** @var array<string,array> judul bagian => nama kolom, untuk formulir panjang */
    public array $bagian;

    /** Kolom yang boleh diisi karyawan sendiri. */
    public array $ess;

    private function __construct(public string $kunci, array $d)
    {
        $this->judul = $d['judul'];
        $this->satuan = $d['satuan'] ?? mb_strtolower($d['judul']);
        $this->izin = $d['izin'];
        $this->grup = $d['grup'];
        $this->model = $d['model'] ?? 'App\\Models\\'.Str::studly($kunci);
        foreach ($d['kolom'] as $n => $u) {
            $this->kolom[$n] = new Kolom($n, $u);
        }
        $this->daftar = $d['daftar'] ?? array_slice(array_keys($this->kolom), 0, 5);
        $this->cari = $d['cari'] ?? array_values(array_intersect(['nama', 'judul', 'kode', 'nomor'], array_keys($this->kolom)));
        $this->saring = $d['saring'] ?? array_keys(array_filter($this->kolom, fn (Kolom $k) => $k->tipe === 'pilih' && in_array($k->nama, $this->daftar, true)));
        $this->urut = $d['urut'] ?? '-id';
        $this->bantuan = $d['bantuan'] ?? '';
        $this->aksi = $d['aksi'] ?? [];
        $this->bolehTambah = $d['tambah'] ?? true;
        $this->bolehHapus = $d['hapus'] ?? true;
        $this->bagian = $d['bagian'] ?? [];
        $this->ess = $d['ess'] ?? [];
        $this->dengan = array_values(array_map(fn (Kolom $k) => $k->namaRelasi(), array_filter($this->kolom, fn (Kolom $k) => $k->tipe === 'relasi')));
    }

    public static function semua(): array
    {
        if (self::$semua === null) {
            self::$semua = [];
            foreach (glob(__DIR__.'/definisi/*.php') as $f) {
                foreach (require $f as $k => $d) {
                    self::$semua[$k] = $d;
                }
            }
        }

        return self::$semua;
    }

    public static function ada(string $kunci): bool
    {
        return isset(self::semua()[$kunci]);
    }

    public static function ambil(string $kunci): self
    {
        abort_unless(self::ada($kunci), 404);

        return new self($kunci, self::semua()[$kunci]);
    }

    /** Kolom berisi angka gaji atau rekening, hanya untuk peran yang punya izin gaji. */
    private const KOLOM_GAJI = [
        'karyawan' => ['gaji_pokok', 'upah_harian', 'kelompok_gaji_id', 'bank', 'rekening', 'rekening_nama', 'tahan_gaji', 'status_ptkp', 'metode_pajak', 'dtp', 'pajak_disetahunkan', 'neto_sebelumnya', 'pph_sebelumnya'],
        'riwayat_karier' => ['gaji_lama', 'gaji_baru'], 'lembur' => ['upah'], 'jabatan' => ['grade_id'],
    ];

    public function batasi(User $u): self
    {
        if (! $u->bisa('gaji')) {
            foreach (self::KOLOM_GAJI[$this->kunci] ?? [] as $n) {
                unset($this->kolom[$n]);
            }
            $ada = array_keys($this->kolom);
            $this->daftar = array_values(array_intersect($this->daftar, $ada));
            $this->saring = array_values(array_intersect($this->saring, $ada));
            $this->bagian = array_filter(array_map(fn ($b) => array_values(array_intersect($b, $ada)), $this->bagian));
        }

        return $this;
    }

    public function tabel(): string
    {
        return (new $this->model)->getTable();
    }

    public function baru(): Dasar
    {
        $m = new $this->model;
        foreach ($this->kolom as $k) {
            if (isset($k->opsi['bawaan'])) {
                $m->{$k->nama} = $k->opsi['bawaan'] === 'hari_ini' ? today() : $k->opsi['bawaan'];
            }
        }

        return $m;
    }

    public function kueri(User $u): Builder
    {
        return Lingkup::terapkan($this->model::query(), $u)->with($this->dengan);
    }

    public function saringan(Builder $q, array $isi): Builder
    {
        $t = $this->tabel();
        if ($cari = trim((string) ($isi['cari'] ?? ''))) {
            $q->where(function ($w) use ($cari, $t) {
                $pola = '%'.addcslashes($cari, '%_\\').'%';
                foreach ($this->cari as $c) {
                    if (str_contains($c, '.')) {
                        [$r, $k] = explode('.', $c);
                        $w->orWhereHas($r, fn ($x) => $x->where($k, 'like', $pola));
                    } else {
                        $w->orWhere("$t.$c", 'like', $pola);
                    }
                }
            });
        }
        foreach ($this->saring as $s) {
            if (isset($isi[$s]) && $isi[$s] !== '') {
                $q->where("$t.$s", $isi[$s]);
            }
        }
        if (! empty($isi['dari']) && $w = $this->kolomTanggal()) {
            $q->where("$t.$w", '>=', $isi['dari']);
        }
        if (! empty($isi['sampai']) && $w = $this->kolomTanggal()) {
            $q->where("$t.$w", '<=', $isi['sampai'].($this->kolom[$w]->tipe === 'waktu' ? ' 23:59:59' : ''));
        }
        $urut = $isi['urut'] ?? $this->urut;
        $arah = str_starts_with($urut, '-') ? 'desc' : 'asc';
        $kol = ltrim($urut, '-');
        if ($kol !== 'id' && ! isset($this->kolom[$kol])) {
            $kol = 'id';
        }

        return $q->orderBy("$t.$kol", $arah)->orderBy("$t.id", 'desc');
    }

    public function kolomTanggal(): ?string
    {
        foreach ($this->daftar as $d) {
            if (in_array($this->kolom[$d]->tipe ?? '', ['tanggal', 'waktu'], true)) {
                return $d;
            }
        }

        return null;
    }

    public function aturan(?Dasar $m = null): array
    {
        $r = [];
        foreach ($this->kolom as $k) {
            $r[$k->nama] = $k->aturan($m, $this->tabel());
        }

        return $r;
    }

    public function label(): array
    {
        return array_map(fn (Kolom $k) => mb_strtolower($k->label), $this->kolom);
    }

    /** Kolom tambahan yang dibuat pengguna, disimpan di kolom "kustom". */
    public static function kustom(string $modul): array
    {
        return KolomKustom::where('modul', $modul)->orderBy('urutan')->get()
            ->mapWithKeys(fn ($k) => [$k->nama => new Kolom($k->nama, $k->label.'|'.($k->jenis === 'pilih' ? 'pilih:'.str_replace(["\r\n", "\n"], ',', trim($k->pilihan)) : $k->jenis).($k->wajib ? '|wajib' : ''))])->all();
    }

    public static function grupIzin(User $u): array
    {
        $h = [];
        foreach (self::semua() as $k => $d) {
            if ($u->bisa($d['izin'])) {
                $h[$d['grup']][$k] = $d['judul'];
            }
        }

        return $h;
    }
}
