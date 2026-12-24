<?php

namespace App\Modul;

use App\Models\Dasar;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Satu kolom isian. Ditulis ringkas: "Label|tipe:argumen|wajib|bantuan=...|bawaan=..." */
class Kolom
{
    public string $label;

    public string $tipe = 'teks';

    public string $arg = '';

    public array $opsi = [];

    /** @var array<string,string> pilihan untuk tipe pilih */
    public array $pilihan = [];

    /** @var array<string,Kolom> kolom di dalam tipe baris */
    public array $isi = [];

    public function __construct(public string $nama, string $uraian)
    {
        $bagian = explode('|', $uraian);
        $this->label = trim($bagian[0]);
        [$this->tipe, $this->arg] = array_pad(explode(':', $bagian[1] ?? 'teks', 2), 2, '');
        foreach (array_slice($bagian, 2) as $o) {
            [$k, $v] = array_pad(explode('=', $o, 2), 2, true);
            $this->opsi[$k] = $v;
        }
        if ($this->tipe === 'pilih' || $this->tipe === 'banyak') {
            foreach (explode(',', $this->arg) as $p) {
                [$k, $l] = array_pad(explode('=', $p, 2), 2, null);
                $this->pilihan[trim($k)] = $l ?? Str::ucfirst(str_replace('_', ' ', trim($k)));
            }
        }
        if ($this->tipe === 'baris') {
            foreach (explode(';', $this->arg) as $p) {
                [$k, $sisa] = explode('=', $p, 2);
                [$l, $t] = array_pad(explode(':', $sisa, 2), 2, 'teks');
                $this->isi[$k] = new self($k, "$l|".str_replace('+', '=', $t));
            }
        }
    }

    public function wajib(): bool
    {
        return isset($this->opsi['wajib']);
    }

    public function rahasia(): bool
    {
        return isset($this->opsi['rahasia']);
    }

    /** Model tujuan untuk tipe relasi, misalnya relasi:departemen. */
    public function kelasRelasi(): string
    {
        return 'App\\Models\\'.($this->arg === 'users' ? 'User' : Str::studly(explode('.', $this->arg)[0]));
    }

    public function kolomLabel(): string
    {
        return explode('.', $this->arg)[1] ?? 'nama';
    }

    public function namaRelasi(): string
    {
        return Str::camel(preg_replace('/_id$/', '', $this->nama));
    }

    public function aturan(?Dasar $m, string $tabel): array
    {
        $r = [$this->wajib() && ! ($this->tipe === 'berkas' && $m?->exists) ? 'required' : 'nullable'];
        $r = [...$r, ...match ($this->tipe) {
            'angka' => ['integer', 'min:'.($this->opsi['min'] ?? 0), 'max:2000000000'],
            'uang' => ['integer', 'min:0', 'max:999999999999'],
            'desimal' => ['numeric', 'min:'.($this->opsi['min'] ?? 0), 'max:999999999'],
            'koordinat' => ['numeric', 'between:-180,180'],
            'tanggal' => ['date'], 'waktu' => ['date'], 'jam' => ['date_format:H:i'],
            'email' => ['email', 'max:190'], 'tautan' => ['url:https,http', 'max:500'],
            'ya' => ['boolean'], 'pilih' => [Rule::in(array_map('strval', array_keys($this->pilihan)))],
            'banyak' => ['array'], 'relasi' => ['integer', Rule::exists((new ($this->kelasRelasi()))->getTable(), 'id')],
            'berkas' => ['file', 'max:10240', 'mimes:pdf,jpg,jpeg,png,webp,doc,docx,xls,xlsx,csv,txt'], 'gambar' => ['image', 'max:5120', 'mimes:jpg,jpeg,png,webp'],
            'teksarea', 'daftar' => ['string', 'max:20000'], 'baris', 'minggu' => ['array', 'max:200'],
            default => ['string', 'max:190'],
        }];
        if (isset($this->opsi['setelah'])) {
            $r[] = 'after_or_equal:'.$this->opsi['setelah'];
        }
        if (isset($this->opsi['unik'])) {
            $r[] = Rule::unique($tabel, $this->nama)->ignore($m?->id);
        }

        return $r;
    }

    /** Ubah isian formulir menjadi nilai untuk disimpan. */
    public function simpan(mixed $v): mixed
    {
        return match ($this->tipe) {
            'ya' => (bool) $v,
            'angka', 'uang' => $v === null ? ($this->wajib() || isset($this->opsi['kosong']) ? null : (int) ($this->opsi['bawaan'] ?? 0)) : (int) $v,
            'desimal' => $v === null ? 0 : (float) $v,
            'daftar' => array_values(array_filter(array_map('trim', preg_split('/\R/', (string) $v)), fn ($x) => $x !== '')),
            'minggu' => array_map(fn ($x) => $x ? (int) $x : null, (array) $v),
            'banyak' => array_values((array) $v),
            'baris' => array_values(array_filter(array_map(function ($b) {
                $h = [];
                foreach ($this->isi as $k => $c) {
                    $h[$k] = in_array($c->tipe, ['angka', 'uang', 'desimal'], true) ? (float) ($b[$k] ?? 0) : ($c->tipe === 'daftar' ? $c->simpan($b[$k] ?? '') : ($c->tipe === 'ya' ? ! empty($b[$k]) : trim((string) ($b[$k] ?? ''))));
                }

                return $h;
            }, (array) $v), fn ($b) => trim(implode('', array_map(fn ($x) => is_array($x) ? implode('', $x) : (string) $x, array_slice($b, 0, 1)))) !== '')),
            default => $v,
        };
    }

    /** Nilai untuk ditampilkan sebagai teks biasa, juga dipakai ekspor. */
    public function teks(Dasar $m): string
    {
        $v = $m->{$this->nama};
        if ($v === null || $v === '') {
            return '';
        }

        return match ($this->tipe) {
            'uang' => rp($v), 'angka' => isset($this->opsi['polos']) ? (string) $v : angka($v, 0), 'desimal' => angka($v), 'tanggal' => tgl($v), 'waktu' => tgl_jam($v),
            'ya' => $v ? 'Ya' : 'Tidak', 'pilih' => $this->pilihan[$v] ?? (string) $v,
            'banyak' => implode(', ', array_map(fn ($x) => $this->pilihan[$x] ?? $x, (array) $v)),
            'relasi' => (string) $m->{$this->namaRelasi()}?->{$this->kolomLabel()},
            'baris' => count((array) $v).' baris', 'daftar' => implode(', ', (array) $v), 'minggu' => count(array_filter((array) $v)).' hari kerja',
            'berkas', 'gambar' => 'Ada berkas',
            default => (string) $v,
        };
    }

    public function berupaAngka(): bool
    {
        return in_array($this->tipe, ['uang', 'angka', 'desimal'], true);
    }
}
