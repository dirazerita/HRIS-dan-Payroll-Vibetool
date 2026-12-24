<?php

namespace App\Http\Controllers;

use App\Dukungan\Audit;
use App\Dukungan\Lingkup;
use App\Layanan\AlurPengajuan;
use App\Layanan\TabelBerkas;
use App\Models\Dasar;
use App\Models\Karyawan;
use App\Models\Persetujuan;
use App\Modul\AksiModul;
use App\Modul\Modul;
use App\Modul\Pengait;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Throwable;

class ModulController extends Controller
{
    private function modul(string $kunci, string $tingkat = 'lihat'): Modul
    {
        $m = Modul::ambil($kunci)->batasi($this->u());
        $this->harus($m->izin, $tingkat);

        return $m;
    }

    private function cari(Modul $m, int $id): Dasar
    {
        return $m->kueri($this->u())->findOrFail($id);
    }

    public function daftar(Request $r, string $kunci)
    {
        $m = $this->modul($kunci);

        return view('modul.daftar', ['m' => $m, 'baris' => $m->saringan($m->kueri($this->u()), $r->query())->paginate(25)->withQueryString(), 'kelola' => $this->u()->bisa($m->izin, 'kelola')]);
    }

    public function baru(Request $r, string $kunci)
    {
        $m = $this->modul($kunci, 'kelola');
        abort_unless($m->bolehTambah, 404);
        $x = $m->baru();
        foreach ($r->query() as $k => $v) {
            if (isset($m->kolom[$k]) && is_string($v)) {
                $x->$k = $v;
            }
        }

        return view('modul.formulir', ['m' => $m, 'x' => $x, 'kembali' => $this->kembali($r, "/m/{$kunci}")]);
    }

    public function lihat(string $kunci, int $id)
    {
        $m = $this->modul($kunci);
        $x = $this->cari($m, $id);

        return view('modul.lihat', ['m' => $m, 'x' => $x, 'kelola' => $this->u()->bisa($m->izin, 'kelola'),
            'langkah' => isset(AlurPengajuan::JENIS[$kunci]) ? Persetujuan::with('penyetuju', 'peran', 'diputusOleh')->where('jenis', $kunci)->where('objek_id', $id)->orderBy('langkah')->get() : collect()]);
    }

    public function ubah(Request $r, string $kunci, int $id)
    {
        $m = $this->modul($kunci, 'kelola');

        return view('modul.formulir', ['m' => $m, 'x' => $this->cari($m, $id), 'kembali' => $this->kembali($r, "/m/{$kunci}/{$id}")]);
    }

    public function simpan(Request $r, string $kunci, ?int $id = null)
    {
        $m = $this->modul($kunci, 'kelola');
        abort_if(! $id && ! $m->bolehTambah, 404);
        $x = $id ? $this->cari($m, $id) : new $m->model;
        $isi = $this->validasi($r, $m, $x);
        $this->pastikanLingkup($m, $isi);
        if ($kunci === 'karyawan' && $kustom = Modul::kustom('karyawan')) {
            $sah = $r->validate(array_combine(array_map(fn ($n) => "kustom.$n", array_keys($kustom)), array_values(array_map(fn ($k) => $k->aturan(null, 'karyawan'), $kustom))), [], array_combine(array_map(fn ($n) => "kustom.$n", array_keys($kustom)), array_map(fn ($k) => $k->label, $kustom)));
            $isi['kustom'] = $sah['kustom'] ?? [];
        }
        $berkasLama = [];
        foreach ($m->kolom as $k) {
            if (in_array($k->tipe, ['berkas', 'gambar'], true) && $r->file($k->nama)) {
                $berkasLama[] = $x->{$k->nama};
                $isi[$k->nama] = $r->file($k->nama)->store('unggahan/'.$m->tabel(), 'local');
            }
        }
        DB::transaction(function () use ($x, $isi, $kunci, $id) {
            $x->fill($isi);
            Pengait::sebelumSimpan($kunci, $x);
            $x->save();
            Pengait::sesudahSimpan($kunci, $x, ! $id);
            if (! $id && isset(AlurPengajuan::JENIS[$kunci])) {
                AlurPengajuan::mulai($kunci, $x);
            }
        });
        Storage::disk('local')->delete(array_filter($berkasLama));

        return redirect($this->kembali($r, "/m/{$kunci}"))->with('ok', ucfirst($m->satuan).($id ? ' sudah diperbarui.' : ' sudah ditambahkan.'));
    }

    private function validasi(Request $r, Modul $m, Dasar $x): array
    {
        $aturan = array_filter($m->aturan($x), fn ($k) => ! isset($m->kolom[$k]->opsi['terkunci']), ARRAY_FILTER_USE_KEY);
        foreach ($m->kolom as $k) {
            if ($k->rahasia() && $x->exists && isset($aturan[$k->nama])) {
                $aturan[$k->nama][0] = 'nullable';
            }
        }
        $data = $r->validate($aturan, [], $m->label());
        $isi = [];
        foreach ($m->kolom as $k) {
            if (isset($k->opsi['terkunci']) || in_array($k->tipe, ['berkas', 'gambar'], true) || ! array_key_exists($k->nama, $data)) {
                continue;
            }
            if ($k->rahasia() && $x->exists && blank($data[$k->nama])) {
                continue; // dikosongkan berarti tidak diganti
            }
            $isi[$k->nama] = $k->simpan($data[$k->nama]);
            if ($k->tipe === 'baris' && $k->wajib() && $isi[$k->nama] === []) {
                throw ValidationException::withMessages([$k->nama => "Isi paling sedikit satu baris {$k->label}."]);
            }
        }

        return $isi;
    }

    /** Cegah menulis data untuk karyawan atau perusahaan di luar akses pengguna. */
    private function pastikanLingkup(Modul $m, array $isi): void
    {
        if (isset($m->kolom['karyawan_id']) && ! empty($isi['karyawan_id']) && ! Lingkup::boleh($this->u(), (int) $isi['karyawan_id'])) {
            throw ValidationException::withMessages(['karyawan_id' => 'Karyawan ini di luar akses Anda.']);
        }
        if (! empty($isi['perusahaan_id'])) {
            $this->harusPerusahaan((int) $isi['perusahaan_id']);
        }
    }

    public function hapus(Request $r, string $kunci, int $id)
    {
        $m = $this->modul($kunci, 'kelola');
        abort_unless($m->bolehHapus, 404);
        $x = $this->cari($m, $id);
        Pengait::sebelumHapus($kunci, $x);
        $berkas = array_filter(array_map(fn ($k) => in_array($k->tipe, ['berkas', 'gambar'], true) ? $x->{$k->nama} : null, $m->kolom));
        try {
            $x->delete();
        } catch (QueryException) {
            return back()->with('gagal', ucfirst($m->satuan).' ini masih dipakai data lain, jadi tidak bisa dihapus.');
        }
        Storage::disk('local')->delete($berkas);

        return redirect("/m/{$kunci}")->with('ok', ucfirst($m->satuan).' sudah dihapus.');
    }

    public function aksi(Request $r, string $kunci, int $id, string $aksi)
    {
        $m = $this->modul($kunci, 'kelola');
        abort_unless(isset($m->aksi[$aksi]), 404);

        return back()->with('ok', AksiModul::$aksi($this->cari($m, $id), $r));
    }

    public function ekspor(Request $r, string $kunci)
    {
        $m = $this->modul($kunci);
        $kolom = array_filter($m->kolom, fn ($k) => ! in_array($k->tipe, ['berkas', 'gambar'], true) && ! $k->rahasia());
        $isi = [['ID', ...array_values(array_map(fn ($k) => $k->label, $kolom))]];
        foreach ($m->saringan($m->kueri($this->u()), $r->query())->limit(20000)->get() as $x) {
            $isi[] = [$x->id, ...array_values(array_map(fn ($k) => $k->berupaAngka() ? (float) $x->{$k->nama} : $k->teks($x), $kolom))];
        }
        Audit::tulis('diekspor', $m->tabel(), null, null, ['baris' => count($isi) - 1]);

        return TabelBerkas::unduh($m->judul, [$m->judul => $isi], $r->query('bentuk') === 'csv' ? 'csv' : 'xlsx');
    }

    public function templat(string $kunci)
    {
        $m = $this->modul($kunci, 'kelola');
        $kolom = $this->kolomImpor($m);

        return TabelBerkas::unduh("Templat {$m->judul}", ['Isi di sini' => [array_map(fn ($k) => $k->label.($k->wajib() ? ' *' : ''), array_values($kolom))],
            'Petunjuk' => [['Kolom', 'Isi yang diterima'], ...array_values(array_map(fn ($k) => [$k->label, match ($k->tipe) {
                'pilih' => implode(' / ', $k->pilihan), 'tanggal' => 'Tanggal, contoh 2027-01-31', 'jam' => 'Jam, contoh 08:00', 'ya' => 'Ya atau Tidak', 'uang' => 'Angka tanpa titik', 'relasi' => $k->arg === 'karyawan' ? 'NIK karyawan atau nama lengkap' : 'Nama persis seperti di aplikasi', default => $k->opsi['bantuan'] ?? 'Teks'
            }], $kolom))]]);
    }

    private function kolomImpor(Modul $m): array
    {
        return array_filter($m->kolom, fn ($k) => ! isset($k->opsi['terkunci']) && in_array($k->tipe, ['teks', 'teksarea', 'angka', 'uang', 'desimal', 'koordinat', 'tanggal', 'waktu', 'jam', 'email', 'tautan', 'ya', 'pilih', 'relasi'], true));
    }

    public function impor(Request $r, string $kunci)
    {
        $m = $this->modul($kunci, 'kelola');
        abort_unless($m->bolehTambah, 404);
        $r->validate(['berkas_impor' => 'required|file|max:10240|mimes:xlsx,xls,csv,txt'], [], ['berkas_impor' => 'berkas']);
        $baris = TabelBerkas::baca($r->file('berkas_impor')->getRealPath(), $r->file('berkas_impor')->getClientOriginalExtension());
        $kepala = array_map(fn ($x) => mb_strtolower(trim(rtrim(trim((string) $x), '*'))), array_shift($baris) ?? []);
        $kolom = $this->kolomImpor($m);
        $peta = [];
        foreach ($kolom as $k) {
            if (($i = array_search(mb_strtolower($k->label), $kepala, true)) !== false) {
                $peta[$i] = $k;
            }
        }
        if (! $peta) {
            return back()->with('gagal', 'Judul kolom di berkas tidak dikenali. Unduh templat lalu isi di sana.');
        }
        $galat = [];
        $n = 0;
        DB::beginTransaction();
        foreach ($baris as $no => $b) {
            if (trim(implode('', array_map('strval', $b))) === '') {
                continue;
            }
            if (count($galat) >= 20) {
                break;
            }
            try {
                $isi = [];
                foreach ($peta as $i => $k) {
                    $isi[$k->nama] = TabelBerkas::nilaiImpor($k, $b[$i] ?? null);
                }
                foreach ($kolom as $k) { // kolom wajib yang tidak diisi memakai nilai bawaannya
                    if ($k->wajib() && isset($k->opsi['bawaan']) && ($isi[$k->nama] ?? null) === null) {
                        $isi[$k->nama] = $k->opsi['bawaan'] === 'hari_ini' ? today()->toDateString() : $k->opsi['bawaan'];
                    }
                }
                $x = $m->baru();
                $aturan = array_intersect_key($m->aturan($x), $isi + array_filter($kolom, fn ($k) => $k->wajib()));
                $sah = Validator::make($isi, $aturan, [], $m->label())->validate();
                $this->pastikanLingkup($m, $sah);
                $x->fill(array_filter(array_map(fn ($nama) => $m->kolom[$nama]->simpan($sah[$nama]), array_combine(array_keys($sah), array_keys($sah))), fn ($v) => $v !== null));
                Pengait::sebelumSimpan($kunci, $x);
                $x->save();
                Pengait::sesudahSimpan($kunci, $x, true);
                if (isset(AlurPengajuan::JENIS[$kunci])) {
                    AlurPengajuan::mulai($kunci, $x);
                }
                $n++;
            } catch (ValidationException $e) {
                $galat[] = 'Baris '.($no + 2).': '.collect($e->errors())->flatten()->first();
            } catch (Throwable $e) {
                $galat[] = 'Baris '.($no + 2).': data tidak bisa disimpan'.($e instanceof QueryException ? ', mungkin sudah ada' : '');
            }
        }
        if ($galat) {
            DB::rollBack();

            return back()->with('gagal', 'Tidak ada yang diimpor. Perbaiki baris ini lalu unggah lagi.')->withErrors($galat);
        }
        DB::commit();
        Audit::tulis('diimpor', $m->tabel(), null, null, ['baris' => $n]);

        return redirect("/m/{$kunci}")->with('ok', "{$n} {$m->satuan} sudah diimpor.");
    }

    private function kembali(Request $r, string $bawaan): string
    {
        $k = (string) $r->input('kembali', '');

        return preg_match('~^/(?!/)[\w\-/?=&%.#]*$~', $k) ? $k : $bawaan;
    }
}
