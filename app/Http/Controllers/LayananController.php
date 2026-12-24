<?php

namespace App\Http\Controllers;

use App\Dukungan\Lingkup;
use App\Layanan\Pemberitahuan;
use App\Models\BacaPengumuman;
use App\Models\BalasanTiket;
use App\Models\IkutSurvei;
use App\Models\JawabanSurvei;
use App\Models\Karyawan;
use App\Models\LaporanPelanggaran;
use App\Models\Pengumuman;
use App\Models\PesanLaporan;
use App\Models\Proyek;
use App\Models\SuasanaHati;
use App\Models\Survei;
use App\Models\Tiket;
use App\Models\Tugas;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/** Sisi HR dari tiket, laporan pelanggaran, survei, dan papan tugas. */
class LayananController extends Controller
{
    private function tiketku()
    {
        $this->harus('keterlibatan');

        return Lingkup::terapkan(Tiket::with('karyawan.departemen', 'petugas'), $this->u());
    }

    public function tiket(Request $r)
    {
        $s = $r->query('status', 'terbuka');

        return view('layanan.tiket', ['daftar' => $this->tiketku()->when($s === 'terbuka', fn ($q) => $q->where('status', '!=', 'selesai'))->when(! in_array($s, ['terbuka', 'semua'], true), fn ($q) => $q->where('status', $s))->latest('id')->paginate(30)->withQueryString(), 's' => $s,
            'rata' => $this->tiketku()->whereNotNull('nilai')->avg('nilai'), 'lama' => $this->tiketku()->whereNotNull('selesai_pada')->latest('id')->limit(200)->get()->avg(fn ($t) => $t->created_at->diffInHours($t->selesai_pada))]);
    }

    public function lihatTiket(int $id)
    {
        return view('layanan.tiket-lihat', ['t' => $this->tiketku()->findOrFail($id), 'balasan' => BalasanTiket::with('user')->where('tiket_id', $id)->oldest('id')->get(), 'kelola' => $this->u()->bisa('keterlibatan', 'kelola'),
            'petugas' => User::with('peran')->where('aktif', true)->get()->filter(fn ($u) => $u->lingkup() === 'semua' && $u->bisa('keterlibatan', 'kelola'))]);
    }

    public function balasTiket(Request $r, int $id)
    {
        $this->harus('keterlibatan', 'kelola');
        $t = $this->tiketku()->findOrFail($id);
        $d = $r->validate(['isi' => 'nullable|string|max:10000', 'internal' => 'nullable|boolean', 'status' => 'required|in:baru,dikerjakan,menunggu,selesai', 'prioritas' => 'required|in:rendah,sedang,tinggi', 'petugas_id' => 'nullable|exists:users,id']);
        if (filled($d['isi'] ?? null)) {
            BalasanTiket::create(['tiket_id' => $id, 'user_id' => $this->u()->id, 'isi' => $d['isi'], 'internal' => $r->boolean('internal')]);
            if (! $r->boolean('internal')) {
                Pemberitahuan::kirim($t->karyawan, "Balasan untuk tiket {$t->nomor}", Str::limit($d['isi'], 120), "/saya/tiket/{$id}", true);
            }
        }
        $t->update(['status' => $d['status'], 'prioritas' => $d['prioritas'], 'petugas_id' => $d['petugas_id'] ?? $t->petugas_id ?? $this->u()->id, 'selesai_pada' => $d['status'] === 'selesai' ? ($t->selesai_pada ?? now()) : null]);

        return back()->with('ok', 'Tiket diperbarui.');
    }

    // ---- Laporan pelanggaran ----

    public function pelanggaran()
    {
        $this->harus('pelanggaran');

        return view('layanan.pelanggaran', ['daftar' => LaporanPelanggaran::latest('id')->paginate(30), 'l' => null]);
    }

    public function lihatPelanggaran(int $id)
    {
        $this->harus('pelanggaran');

        return view('layanan.pelanggaran-lihat', ['l' => LaporanPelanggaran::findOrFail($id), 'pesan' => PesanLaporan::where('laporan_pelanggaran_id', $id)->oldest('id')->get(), 'kelola' => $this->u()->bisa('pelanggaran', 'kelola')]);
    }

    public function balasPelanggaran(Request $r, int $id)
    {
        $this->harus('pelanggaran', 'kelola');
        $l = LaporanPelanggaran::findOrFail($id);
        $d = $r->validate(['isi' => 'nullable|string|max:10000', 'status' => 'required|in:diterima,diselidiki,selesai']);
        if (filled($d['isi'] ?? null)) {
            PesanLaporan::create(['laporan_pelanggaran_id' => $id, 'dari_pelapor' => false, 'isi' => $d['isi']]);
        }
        $l->update(['status' => $d['status']]);

        return back()->with('ok', 'Tersimpan. Pelapor melihat balasan Anda lewat kode laporannya.');
    }

    // ---- Survei dan suasana hati ----

    public function hasilSurvei(int $id)
    {
        $this->harus('keterlibatan');
        $this->harusSemua();
        $s = Survei::findOrFail($id);
        $jawab = JawabanSurvei::where('survei_id', $id)->get()->pluck('jawaban');
        $cukup = $jawab->count() >= max(3, (int) $s->min_jawaban) || ! $s->anonim;
        $h = [];
        foreach ($cukup ? $s->pertanyaan : [] as $i => $p) {
            $isi = $jawab->map(fn ($j) => $j[$i] ?? null)->filter(fn ($x) => $x !== null && $x !== '');
            $h[] = ['tanya' => $p['tanya'], 'jenis' => $p['jenis'], 'n' => $isi->count(), 'rata' => in_array($p['jenis'], ['skala', 'nps'], true) ? $isi->avg() : null,
                'nps' => $p['jenis'] === 'nps' && $isi->count() ? round(($isi->filter(fn ($x) => $x >= 9)->count() - $isi->filter(fn ($x) => $x <= 6)->count()) / $isi->count() * 100) : null,
                'sebar' => $p['jenis'] === 'teks' ? null : $isi->countBy(fn ($x) => (string) $x)->sortKeys()->all(), 'teks' => $p['jenis'] === 'teks' ? $isi->shuffle()->values()->all() : null];
        }

        return view('layanan.survei', ['s' => $s, 'jumlah' => $jawab->count(), 'cukup' => $cukup, 'hasil' => $h, 'undangan' => Karyawan::where('status', 'aktif')->count(), 'ikut' => IkutSurvei::where('survei_id', $id)->count()]);
    }

    public function suasana()
    {
        $this->harus('keterlibatan');
        $this->harusSemua();
        $hari = SuasanaHati::where('tanggal', '>=', today()->subDays(29)->toDateString())->get()->groupBy(fn ($x) => $x->tanggal->toDateString())->map(fn ($g) => ['n' => $g->count(), 'rata' => $g->count() >= 3 ? round($g->avg('nilai'), 2) : null])->sortKeys();
        $dep = SuasanaHati::with('karyawan.departemen')->where('tanggal', '>=', today()->subDays(29)->toDateString())->get()->groupBy(fn ($x) => $x->karyawan->departemen?->nama ?? 'Tanpa departemen')->filter(fn ($g) => $g->pluck('karyawan_id')->unique()->count() >= 3)->map(fn ($g) => round($g->avg('nilai'), 2))->sortDesc();

        return view('layanan.suasana', ['hari' => $hari, 'dep' => $dep]);
    }

    public function bacaPengumuman(int $id)
    {
        $this->harus('keterlibatan');
        $this->harusSemua();
        $p = Pengumuman::findOrFail($id);
        $baca = BacaPengumuman::where('pengumuman_id', $id)->pluck('dibaca_pada', 'karyawan_id');
        $orang = Karyawan::with('departemen')->where('status', 'aktif')->when($p->perusahaan_id, fn ($q) => $q->where('perusahaan_id', $p->perusahaan_id))->when($p->departemen_id, fn ($q) => $q->where('departemen_id', $p->departemen_id))->orderBy('nama')->get();

        return view('layanan.baca', ['p' => $p, 'orang' => $orang, 'baca' => $baca]);
    }

    // ---- Papan tugas ----

    public function papan(Request $r)
    {
        $this->harus('operasional');
        $q = Tugas::with('karyawan', 'proyek')->when($r->query('proyek_id'), fn ($w, $p) => $w->where('proyek_id', $p));
        if ($this->u()->lingkup() !== 'semua' || $this->u()->perusahaan_akses) {
            Lingkup::terapkan($q, $this->u());
        }

        return view('layanan.papan', ['tugas' => $q->orderBy('urutan')->orderByRaw('tenggat is null')->orderBy('tenggat')->limit(400)->get()->groupBy('status'), 'proyek' => Proyek::orderBy('nama')->pluck('nama', 'id'), 'kelola' => $this->u()->bisa('operasional', 'kelola')]);
    }

    public function pindahTugas(Request $r, int $id)
    {
        $this->harus('operasional', 'kelola');
        $t = Tugas::findOrFail($id);
        abort_if($t->karyawan_id && ! Lingkup::boleh($this->u(), $t->karyawan_id), 404);
        $t->update(['status' => $r->validate(['tahap' => 'required|in:rencana,dikerjakan,ditinjau,selesai'])['tahap']]);

        return response()->json(['ok' => true]);
    }
}
