<?php

namespace App\Http\Controllers;

use App\Dukungan\Lingkup;
use App\Layanan\Pemberitahuan;
use App\Layanan\PenilaianKinerja;
use App\Models\HasilKinerja;
use App\Models\Jabatan;
use App\Models\Karyawan;
use App\Models\Kompetensi;
use App\Models\KompetensiJabatan;
use App\Models\KompetensiKaryawan;
use App\Models\Kpi;
use App\Models\Penilaian;
use App\Models\SiklusKinerja;
use Illuminate\Http\Request;

class KinerjaController extends Controller
{
    private function siklus(Request $r): array
    {
        $this->harus('kinerja');
        $semua = SiklusKinerja::latest('mulai')->get();

        return [$semua, $semua->firstWhere('id', (int) $r->query('siklus')) ?? $semua->first()];
    }

    public function hasil(Request $r)
    {
        [$semua, $s] = $this->siklus($r);
        $h = $s ? Lingkup::terapkan(HasilKinerja::with('karyawan.departemen', 'karyawan.jabatan'), $this->u())->where('siklus_kinerja_id', $s->id)->get()->sortByDesc(fn ($x) => $x->nilai_kalibrasi ?: $x->nilai_akhir)->values() : collect();
        $p = $s ? Lingkup::terapkan(Penilaian::query(), $this->u())->where('siklus_kinerja_id', $s->id)->get() : collect();

        return view('kinerja.hasil', ['siklus' => $semua, 's' => $s, 'hasil' => $h, 'selesai' => $p->where('status', 'selesai')->count(), 'jumlah' => $p->count(), 'sebar' => $h->countBy('predikat'), 'kelola' => $this->u()->bisa('kinerja', 'kelola') && $this->u()->lingkup() === 'semua']);
    }

    public function lihat(int $id)
    {
        $this->harus('kinerja');
        $h = Lingkup::terapkan(HasilKinerja::with('karyawan.jabatan', 'siklusKinerja'), $this->u())->findOrFail($id);
        $p = Penilaian::where('siklus_kinerja_id', $h->siklus_kinerja_id)->where('karyawan_id', $h->karyawan_id)->where('status', 'selesai')->get();

        // Nama rekan dan bawahan yang menilai tidak ditampilkan.
        return view('kinerja.lihat', ['h' => $h, 'nilai' => $p->groupBy('peran_penilai')->map(fn ($g) => $g->avg('nilai')), 'komentar' => $p->shuffle(), 'kpi' => Kpi::where('siklus_kinerja_id', $h->siklus_kinerja_id)->where('karyawan_id', $h->karyawan_id)->get(), 'kelola' => $this->u()->bisa('kinerja', 'kelola') && $this->u()->lingkup() === 'semua']);
    }

    public function kalibrasi(Request $r, int $id)
    {
        $this->harus('kinerja', 'kelola');
        $this->harusSemua();
        $s = SiklusKinerja::findOrFail($id);
        abort_unless($s->status === 'kalibrasi', 422, 'Hitung nilai akhir dulu sebelum kalibrasi.');
        $d = $r->validate(['k' => 'required|array', 'k.*.nilai' => 'nullable|numeric|between:0,120', 'k.*.potensi' => 'nullable|integer|between:1,3', 'k.*.catatan' => 'nullable|string|max:1000']);
        foreach (HasilKinerja::where('siklus_kinerja_id', $id)->whereIn('id', array_keys($d['k']))->get() as $h) {
            $b = $d['k'][$h->id];
            $n = filled($b['nilai'] ?? null) ? (float) $b['nilai'] : null;
            $h->update(['nilai_kalibrasi' => $n, 'potensi' => $b['potensi'] ?? null, 'catatan_kalibrasi' => $b['catatan'] ?? null, 'predikat' => PenilaianKinerja::predikat($n ?? (float) $h->nilai_akhir)]);
        }
        if ($r->input('aksi') === 'terbitkan') {
            HasilKinerja::where('siklus_kinerja_id', $id)->get()->each(function ($h) use ($s) {
                $h->update(['terbit' => true]);
                Pemberitahuan::kirim($h->karyawan, "Hasil {$s->nama} sudah terbit", null, '/saya/kinerja');
            });
            $s->update(['status' => 'selesai']);

            return back()->with('ok', 'Hasil penilaian diterbitkan ke karyawan.');
        }

        return back()->with('ok', 'Kalibrasi disimpan.');
    }

    /** Sembilan kotak: kinerja (mendatar) dan potensi (tegak). */
    public function talenta(Request $r)
    {
        [$semua, $s] = $this->siklus($r);
        $this->harusSemua();
        $kotak = [];
        foreach ($s ? Lingkup::terapkan(HasilKinerja::with('karyawan.jabatan'), $this->u())->where('siklus_kinerja_id', $s->id)->get() : [] as $h) {
            $n = $h->nilai_kalibrasi ?: $h->nilai_akhir;
            $kotak[$h->potensi ?: 0][$n >= 85 ? 3 : ($n >= 70 ? 2 : 1)][] = $h->karyawan;
        }

        return view('kinerja.talenta', ['siklus' => $semua, 's' => $s, 'kotak' => $kotak]);
    }

    public function keahlian(Request $r)
    {
        $this->harus('kinerja');
        $k = Lingkup::karyawan(Karyawan::with('jabatan')->where('karyawan.status', 'aktif'), $this->u())->when($r->query('jabatan_id'), fn ($q, $j) => $q->where('jabatan_id', $j))->orderBy('nama')->paginate(40)->withQueryString();
        $butuh = KompetensiJabatan::whereIn('jabatan_id', $k->pluck('jabatan_id')->filter())->get()->groupBy('jabatan_id')->map(fn ($g) => $g->pluck('tingkat', 'kompetensi_id'));
        $punya = KompetensiKaryawan::whereIn('karyawan_id', $k->pluck('id'))->get()->groupBy('karyawan_id')->map(fn ($g) => $g->pluck('tingkat', 'kompetensi_id'));

        return view('kinerja.keahlian', ['karyawan' => $k, 'butuh' => $butuh, 'punya' => $punya, 'komp' => Kompetensi::whereIn('id', $butuh->flatMap(fn ($x) => $x->keys())->merge($punya->flatMap(fn ($x) => $x->keys()))->unique())->orderBy('nama')->get(), 'jabatan' => Jabatan::orderBy('nama')->pluck('nama', 'id')]);
    }
}
