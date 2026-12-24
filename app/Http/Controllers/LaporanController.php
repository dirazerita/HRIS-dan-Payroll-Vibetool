<?php

namespace App\Http\Controllers;

use App\Dukungan\Audit;
use App\Dukungan\Lingkup;
use App\Layanan\LaporanSiap;
use App\Layanan\Pemberitahuan;
use App\Layanan\TabelBerkas;
use App\Models\Absensi;
use App\Models\Karyawan;
use App\Models\LaporanKustom;
use App\Models\User;
use App\Modul\Modul;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class LaporanController extends Controller
{
    public function analitik()
    {
        $this->harus('laporan');
        $u = $this->u();
        $k = Lingkup::karyawan(Karyawan::with('departemen')->where('karyawan.status', 'aktif'), $u)->get();
        $tren = array_slice(LaporanSiap::l_masuk_keluar($u, today()->subMonths(11)->startOfMonth(), today()), 1);
        $umur = $k->filter(fn ($x) => $x->tanggal_lahir)->groupBy(fn ($x) => match (true) {
            ($n = $x->tanggal_lahir->age) < 25 => 'Di bawah 25', $n < 35 => '25 sampai 34', $n < 45 => '35 sampai 44', $n < 55 => '45 sampai 54', default => '55 ke atas'
        })->map->count();
        $masa = $k->groupBy(fn ($x) => match (true) {
            ($n = $x->tanggal_masuk->diffInYears(today())) < 1 => 'Kurang dari 1 tahun', $n < 3 => '1 sampai 3 tahun', $n < 5 => '3 sampai 5 tahun', default => 'Lebih dari 5 tahun'
        })->map->count();
        $urut = fn ($c, $o) => collect($o)->mapWithKeys(fn ($x) => [$x => $c[$x] ?? 0]);
        $absen = Absensi::whereIn('karyawan_id', $k->pluck('id'))->where('tanggal', '>=', today()->subDays(29)->toDateString())->whereNotNull('masuk')->selectRaw('count(*) as n, sum(case when telat_menit > 0 then 1 else 0 end) as telat')->first();
        $gaji = $u->bisa('gaji') && $u->lingkup() === 'semua' ? DB::table('slip_gaji as s')->join('periode_gaji as p', 'p.id', '=', 's.periode_gaji_id')->where('p.simulasi', false)->whereIn('p.status', ['disetujui', 'dibayar'])->when($u->perusahaan_akses, fn ($q, $a) => $q->whereIn('p.perusahaan_id', $a))->where('p.tanggal_bayar', '>=', today()->subMonths(11)->startOfMonth()->toDateString())->groupBy('p.tahun', 'p.bulan')->orderBy('p.tahun')->orderBy('p.bulan')->selectRaw('p.tahun, p.bulan, sum(s.biaya_perusahaan) as biaya, sum(s.bersih) as bersih')->get() : null;

        return view('laporan.analitik', ['jumlah' => $k->count(), 'tren' => $tren, 'dep' => $k->groupBy(fn ($x) => $x->departemen?->nama ?? 'Tanpa departemen')->map->count()->sortDesc(), 'kelamin' => $k->countBy(fn ($x) => ['L' => 'Laki-laki', 'P' => 'Perempuan'][$x->jenis_kelamin] ?? 'Belum diisi'), 'status' => $k->countBy('status_kerja')->sortDesc(), 'umur' => $urut($umur, ['Di bawah 25', '25 sampai 34', '35 sampai 44', '45 sampai 54', '55 ke atas']), 'masa' => $urut($masa, ['Kurang dari 1 tahun', '1 sampai 3 tahun', '3 sampai 5 tahun', 'Lebih dari 5 tahun']),
            'keluar' => array_sum(array_column($tren, 3)), 'rata' => $tren ? array_sum(array_column($tren, 4)) / count($tren) : 0, 'absen' => $absen, 'gaji' => $gaji, 'risiko' => LaporanSiap::risikoKeluar($u)]);
    }

    public function siap()
    {
        $this->harus('laporan');

        return view('laporan.siap', ['daftar' => array_filter(LaporanSiap::DAFTAR, fn ($d) => $this->u()->bisa($d[1]) && ($d[1] !== 'gaji' || $this->u()->lingkup() === 'semua'))]);
    }

    public function lihat(Request $r, string $kunci)
    {
        $this->harus('laporan');
        $r->validate(['dari' => 'nullable|date', 'sampai' => 'nullable|date|after_or_equal:dari']);
        $dari = Carbon::parse($r->query('dari') ?: today()->startOfYear());
        $sampai = Carbon::parse($r->query('sampai') ?: today());
        abort_if($dari->diffInDays($sampai) > 1100, 422, 'Rentang laporan paling panjang 3 tahun.');
        $isi = LaporanSiap::buat($kunci, $this->u(), $dari, $sampai);
        [$judul, , $ket] = LaporanSiap::DAFTAR[$kunci];
        if ($b = $r->query('unduh')) {
            Audit::tulis('diekspor', 'laporan', null, null, ['laporan' => $kunci]);

            return TabelBerkas::unduh($judul, [$judul => $isi], $b === 'csv' ? 'csv' : 'xlsx');
        }

        return view('laporan.lihat', ['kunci' => $kunci, 'judul' => $judul, 'ket' => $ket, 'isi' => $isi, 'dari' => $dari, 'sampai' => $sampai]);
    }

    // ---- Pembuat laporan ----

    public function kustom()
    {
        $this->harus('laporan');

        return view('laporan.kustom', ['daftar' => LaporanKustom::with('user')->where('user_id', $this->u()->id)->latest('id')->get(), 'sumber' => Modul::grupIzin($this->u())]);
    }

    public function formKustom(Request $r, ?int $id = null)
    {
        $this->harus('laporan');
        $l = $id ? LaporanKustom::where('user_id', $this->u()->id)->findOrFail($id) : new LaporanKustom(['sumber' => $r->query('sumber'), 'kolom' => [], 'saring' => [], 'jadwal' => 'tidak']);
        $m = Modul::ambil((string) $l->sumber)->batasi($this->u());
        abort_unless($this->u()->bisa($m->izin), 403);

        return view('laporan.kustom-form', ['l' => $l, 'm' => $m, 'kolom' => self::kolomBoleh($m)]);
    }

    public static function kolomBoleh(Modul $m): array
    {
        return array_filter($m->kolom, fn ($k) => ! $k->rahasia() && ! in_array($k->tipe, ['berkas', 'gambar', 'baris', 'minggu'], true));
    }

    public function simpanKustom(Request $r, ?int $id = null)
    {
        $this->harus('laporan');
        $d = $r->validate(['nama' => 'required|string|max:190', 'sumber' => 'required|string', 'kolom' => 'required|array|min:1', 'saring' => 'nullable|array|max:10', 'saring.*.kolom' => 'nullable|string', 'saring.*.tanda' => 'nullable|in:sama,tidak_sama,lebih,kurang,memuat', 'saring.*.nilai' => 'nullable|string|max:190', 'urut' => 'nullable|string', 'kelompok' => 'nullable|string', 'jadwal' => 'required|in:tidak,harian,mingguan,bulanan', 'penerima' => 'nullable|string|max:500'], ['kolom.required' => 'Pilih paling sedikit satu kolom.']);
        $m = Modul::ambil($d['sumber'])->batasi($this->u());
        abort_unless($this->u()->bisa($m->izin), 403);
        $boleh = self::kolomBoleh($m);
        foreach (array_filter(array_map('trim', explode(',', (string) ($d['penerima'] ?? '')))) as $e) {
            if (! User::where('email', $e)->where('aktif', true)->exists()) {
                return back()->withInput()->with('gagal', "Penerima harus pengguna aplikasi ini. {$e} tidak terdaftar.");
            }
        }
        $isi = ['nama' => $d['nama'], 'sumber' => $d['sumber'], 'kolom' => array_values(array_intersect(array_keys($boleh), $d['kolom'])), 'saring' => array_values(array_filter($d['saring'] ?? [], fn ($s) => isset($boleh[$s['kolom'] ?? '']) && filled($s['nilai'] ?? null) && ! empty($s['tanda']))), 'urut' => isset($boleh[$d['urut'] ?? '']) ? $d['urut'] : null, 'kelompok' => isset($boleh[$d['kelompok'] ?? '']) ? $d['kelompok'] : null, 'jadwal' => $d['jadwal'], 'penerima' => $d['penerima'] ?? null];
        $l = $id ? tap(LaporanKustom::where('user_id', $this->u()->id)->findOrFail($id))->update($isi) : LaporanKustom::create($isi + ['user_id' => $this->u()->id]);

        return redirect("/laporan/kustom/{$l->id}")->with('ok', 'Laporan disimpan.');
    }

    /** @return array{0:array,1:?array} baris dan ringkasan kelompok */
    public static function jalankan(LaporanKustom $l, User $u): array
    {
        $m = Modul::ambil($l->sumber)->batasi($u);
        abort_unless($u->bisa($m->izin), 403);
        $boleh = self::kolomBoleh($m);
        $q = $m->kueri($u);
        $t = $m->tabel();
        foreach ($l->saring ?? [] as $s) {
            if (! $k = $boleh[$s['kolom']] ?? null) {
                continue;
            }
            $tanda = ['sama' => '=', 'tidak_sama' => '!=', 'lebih' => '>', 'kurang' => '<', 'memuat' => 'like'][$s['tanda']];
            $nilai = $tanda === 'like' ? '%'.addcslashes($s['nilai'], '%_\\').'%' : $s['nilai'];
            if ($k->tipe === 'relasi') {
                $cari = fn ($w) => $w->where($k->kolomLabel(), $tanda === '!=' ? '=' : $tanda, $nilai);
                $tanda === '!=' ? $q->whereDoesntHave($k->namaRelasi(), $cari) : $q->whereHas($k->namaRelasi(), $cari);
            } else {
                $q->where("$t.{$k->nama}", $tanda, $nilai);
            }
        }
        $data = $q->orderBy($l->urut && isset($boleh[$l->urut]) ? "$t.{$l->urut}" : "$t.id")->limit(10000)->get();
        $kolom = array_values(array_filter(array_map(fn ($n) => $boleh[$n] ?? null, $l->kolom ?? [])));
        $baris = [array_map(fn ($k) => $k->label, $kolom), ...$data->map(fn ($x) => array_map(fn ($k) => $k->berupaAngka() ? (float) $x->{$k->nama} : $k->teks($x), $kolom))->all()];
        $ringkas = null;
        if ($g = $boleh[$l->kelompok] ?? null) {
            $angka = array_values(array_filter($kolom, fn ($k) => $k->berupaAngka()));
            $ringkas = [[$g->label, 'Jumlah data', ...array_map(fn ($k) => 'Total '.mb_strtolower($k->label), $angka)], ...$data->groupBy(fn ($x) => $g->teks($x) ?: 'Belum diisi')->map(fn ($x, $n) => [$n, $x->count(), ...array_map(fn ($k) => (float) $x->sum($k->nama), $angka)])->sortKeys()->values()->all()];
        }

        return [$baris, $ringkas];
    }

    public function lihatKustom(Request $r, int $id)
    {
        $this->harus('laporan');
        $l = LaporanKustom::where('user_id', $this->u()->id)->findOrFail($id);
        [$baris, $ringkas] = self::jalankan($l, $this->u());
        if ($r->query('unduh')) {
            Audit::tulis('diekspor', 'laporan', $l->id, null, ['laporan' => $l->nama]);

            return TabelBerkas::unduh($l->nama, array_filter(['Data' => $baris, 'Ringkasan' => $ringkas]));
        }

        return view('laporan.kustom-lihat', ['l' => $l, 'isi' => $baris, 'ringkas' => $ringkas]);
    }

    public function hapusKustom(int $id)
    {
        LaporanKustom::where('user_id', $this->u()->id)->findOrFail($id)->delete();

        return redirect('/laporan/kustom')->with('ok', 'Laporan dihapus.');
    }

    /** Penjadwal: memberi tahu penerima bahwa laporan baru siap. Isinya tetap dibuka di dalam aplikasi. */
    public static function kirimTerjadwal(): int
    {
        $n = 0;
        foreach (LaporanKustom::with('user')->where('jadwal', '!=', 'tidak')->get() as $l) {
            $jatuh = match ($l->jadwal) {
                'harian' => true, 'mingguan' => today()->isMonday(), default => today()->day === 1
            };
            if (! $jatuh || $l->terakhir_kirim?->isToday() || ! $l->user?->aktif) {
                continue;
            }
            Pemberitahuan::kirim($l->user, "Laporan {$l->nama} siap", null, "/laporan/kustom/{$l->id}", true);
            foreach (User::whereIn('email', array_map('trim', explode(',', (string) $l->penerima)))->where('id', '!=', $l->user_id)->get() as $u) {
                rescue(function () use ($l, $u) {
                    [$b, $g] = self::jalankan($l, $u); // memakai batas data penerima sendiri
                    Pemberitahuan::kirim($u, "Laporan {$l->nama}", (count($b) - 1).' baris data.'.($g ? ' '.collect(array_slice($g, 1, 8))->map(fn ($x) => "{$x[0]}: {$x[1]}")->implode(', ') : ''), null, true);
                }, null, false);
            }
            $l->forceFill(['terakhir_kirim' => now()])->saveQuietly();
            $n++;
        }

        return $n;
    }
}
