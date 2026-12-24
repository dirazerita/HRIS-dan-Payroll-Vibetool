<?php

namespace App\Http\Controllers;

use App\Layanan\AlurPengajuan;
use App\Layanan\Otomasi;
use App\Layanan\Pemberitahuan;
use App\Layanan\SiarPengumuman;
use App\Layanan\TugasHarian;
use App\Models\Artikel;
use App\Models\BacaPengumuman;
use App\Models\BalasanTiket;
use App\Models\Hadiah;
use App\Models\HasilKinerja;
use App\Models\HasilKunci;
use App\Models\IkutSurvei;
use App\Models\InsidenK3;
use App\Models\JawabanSurvei;
use App\Models\Karyawan;
use App\Models\KemajuanKursus;
use App\Models\Kiriman;
use App\Models\Komentar;
use App\Models\Kpi;
use App\Models\Kursus;
use App\Models\LaporanPelanggaran;
use App\Models\Lowongan;
use App\Models\MinatInternal;
use App\Models\Obrolan11;
use App\Models\Pelatihan;
use App\Models\Pengembangan;
use App\Models\Pengumuman;
use App\Models\Penilaian;
use App\Models\PesanLaporan;
use App\Models\PesanRuang;
use App\Models\PesertaPelatihan;
use App\Models\Ruang;
use App\Models\Sertifikat;
use App\Models\SetujuArtikel;
use App\Models\SuasanaHati;
use App\Models\Suka;
use App\Models\Survei;
use App\Models\Tiket;
use App\Models\Tugas;
use App\Models\Tujuan;
use App\Models\TukarHadiah;
use App\Models\UmpanBalik;
use App\Modul\Pengait;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Bagian halaman karyawan untuk komunikasi, kinerja, dan belajar. */
class KomunitasController extends Controller
{
    private function k(): Karyawan
    {
        return $this->u()->karyawan ?? abort(403, 'Akun ini tidak terhubung ke data karyawan.');
    }

    // ---- Pengumuman dan kebijakan ----

    public function pengumuman()
    {
        return view('saya.pengumuman', ['daftar' => SiarPengumuman::untuk($this->k())->paginate(15)]);
    }

    public function lihatPengumuman(int $id)
    {
        $p = SiarPengumuman::untuk($this->k())->whereKey($id)->firstOrFail();

        return view('saya.pengumuman-lihat', ['p' => $p, 'baca' => BacaPengumuman::where(['pengumuman_id' => $id, 'karyawan_id' => $this->k()->id])->first()]);
    }

    public function bacaPengumuman(int $id)
    {
        SiarPengumuman::untuk($this->k())->whereKey($id)->firstOrFail();
        BacaPengumuman::firstOrCreate(['pengumuman_id' => $id, 'karyawan_id' => $this->k()->id], ['dibaca_pada' => now()]);

        return back()->with('ok', 'Terima kasih, tercatat sudah dibaca.');
    }

    public function kebijakan(Request $r)
    {
        $q = trim((string) $r->query('cari'));

        return view('saya.kebijakan', ['daftar' => Artikel::where('terbit', true)->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('judul', 'like', '%'.addcslashes($q, '%_\\').'%')->orWhere('isi', 'like', '%'.addcslashes($q, '%_\\').'%')))->orderBy('kategori')->orderBy('judul')->get()]);
    }

    public function lihatKebijakan(int $id)
    {
        $a = Artikel::where('terbit', true)->findOrFail($id);

        return view('saya.kebijakan-lihat', ['a' => $a, 'setuju' => SetujuArtikel::where(['artikel_id' => $id, 'karyawan_id' => $this->k()->id, 'versi' => $a->versi])->first()]);
    }

    public function setujuKebijakan(int $id)
    {
        $a = Artikel::where('terbit', true)->findOrFail($id);
        SetujuArtikel::firstOrCreate(['artikel_id' => $id, 'karyawan_id' => $this->k()->id, 'versi' => $a->versi], ['disetujui_pada' => now()]);

        return back()->with('ok', 'Pernyataan Anda tercatat.');
    }

    // ---- Lini masa ----

    public function linimasa()
    {
        $k = $this->k();

        return view('saya.linimasa', ['k' => $k, 'daftar' => Kiriman::with('karyawan.jabatan', 'komentar.karyawan')->withCount('suka')->whereHas('karyawan', fn ($q) => $q->where('perusahaan_id', $k->perusahaan_id))->latest('id')->paginate(15),
            'disukai' => Suka::where('karyawan_id', $k->id)->pluck('kiriman_id')->flip(), 'pujian' => UmpanBalik::with('dari', 'ke')->where('jenis', 'pujian')->where('terbuka', true)->whereHas('ke', fn ($q) => $q->where('perusahaan_id', $k->perusahaan_id))->latest('id')->limit(8)->get(),
            'ultah' => Karyawan::where('perusahaan_id', $k->perusahaan_id)->where('status', 'aktif')->whereNotNull('tanggal_lahir')->get()->filter(fn ($x) => $x->tanggal_lahir->format('md') === today()->format('md'))]);
    }

    private function kiriman(int $id): Kiriman
    {
        return Kiriman::whereHas('karyawan', fn ($q) => $q->where('perusahaan_id', $this->k()->perusahaan_id))->findOrFail($id);
    }

    public function kirim(Request $r)
    {
        $d = $r->validate(['isi' => 'required|string|max:3000']);
        Kiriman::create(['karyawan_id' => $this->k()->id, 'isi' => $d['isi']]);

        return back();
    }

    public function komentar(Request $r, int $id)
    {
        $x = $this->kiriman($id);
        $d = $r->validate(['isi' => 'required|string|max:1000']);
        Komentar::create(['kiriman_id' => $x->id, 'karyawan_id' => $this->k()->id, 'isi' => $d['isi']]);
        if ($x->karyawan_id !== $this->k()->id) {
            Pemberitahuan::kirim($x->karyawan, $this->k()->nama.' mengomentari kiriman Anda', Str::limit($d['isi'], 100), '/saya/linimasa');
        }

        return back();
    }

    public function suka(int $id)
    {
        $x = $this->kiriman($id);
        $s = Suka::where(['kiriman_id' => $x->id, 'karyawan_id' => $this->k()->id]);
        $s->exists() ? $s->delete() : Suka::create(['kiriman_id' => $x->id, 'karyawan_id' => $this->k()->id]);

        return back();
    }

    public function hapusKiriman(int $id)
    {
        $x = $this->kiriman($id);
        abort_unless($x->karyawan_id === $this->k()->id || $this->u()->bisa('keterlibatan', 'kelola'), 403);
        $x->delete();

        return back()->with('ok', 'Kiriman dihapus.');
    }

    // ---- Pujian, umpan balik, poin ----

    public static function poin(int $karyawanId): int
    {
        return (int) UmpanBalik::where('ke_id', $karyawanId)->where('jenis', 'pujian')->sum('poin') - (int) TukarHadiah::where('karyawan_id', $karyawanId)->whereIn('status', ['diajukan', 'disetujui'])->sum('poin');
    }

    /** Poin yang boleh dibagikan tiap orang per bulan. */
    private const JATAH_POIN = 100;

    private static function sisaPoinBeri(int $id): int
    {
        return self::JATAH_POIN - (int) UmpanBalik::where('dari_id', $id)->where('created_at', '>=', now()->startOfMonth())->sum('poin');
    }

    public function pujian()
    {
        $k = $this->k();

        return view('saya.pujian', ['k' => $k, 'rekan' => Karyawan::where('perusahaan_id', $k->perusahaan_id)->where('status', 'aktif')->where('id', '!=', $k->id)->orderBy('nama')->pluck('nama', 'id'),
            'terima' => UmpanBalik::with('dari')->where('ke_id', $k->id)->where('jenis', '!=', 'permintaan')->latest('id')->limit(30)->get(), 'poin' => self::poin($k->id), 'jatah' => self::sisaPoinBeri($k->id), 'hadiah' => Hadiah::where('aktif', true)->where('stok', '>', 0)->orderBy('poin')->get(),
            'minta' => UmpanBalik::with('dari')->where('ke_id', $k->id)->where('jenis', 'permintaan')->latest('id')->limit(10)->get()]);
    }

    public function beriPujian(Request $r)
    {
        $k = $this->k();
        $d = $r->validate(['ke_id' => 'required|integer', 'jenis' => 'required|in:pujian,masukan,permintaan', 'isi' => 'required|string|max:2000', 'poin' => 'nullable|integer|min:0|max:50', 'lencana' => 'nullable|in:Kerja sama,Inisiatif,Melayani,Teliti,Pemimpin', 'terbuka' => 'nullable|boolean'], [], ['ke_id' => 'rekan']);
        $ke = Karyawan::where('perusahaan_id', $k->perusahaan_id)->where('status', 'aktif')->where('id', '!=', $k->id)->findOrFail($d['ke_id']);
        $poin = $d['jenis'] === 'pujian' ? (int) ($d['poin'] ?? 0) : 0;
        if ($poin > self::sisaPoinBeri($k->id)) {
            throw ValidationException::withMessages(['poin' => 'Jatah poin bulan ini tinggal '.self::sisaPoinBeri($k->id).'.']);
        }
        UmpanBalik::create(['dari_id' => $k->id, 'ke_id' => $ke->id, 'jenis' => $d['jenis'], 'isi' => $d['isi'], 'poin' => $poin, 'lencana' => $d['jenis'] === 'pujian' ? ($d['lencana'] ?? null) : null, 'terbuka' => $d['jenis'] === 'pujian' && $r->boolean('terbuka')]);
        Pemberitahuan::kirim($ke, match ($d['jenis']) {
            'pujian' => "{$k->nama} memberi pujian".($poin ? " dan {$poin} poin" : ''), 'masukan' => "{$k->nama} memberi masukan", default => "{$k->nama} meminta masukan dari Anda"
        }, Str::limit($d['isi'], 120), '/saya/pujian');

        return back()->with('ok', 'Terkirim ke '.$ke->nama.'.');
    }

    public function tukarPoin(int $id)
    {
        $k = $this->k();
        $x = DB::transaction(function () use ($id, $k) {
            Karyawan::whereKey($k->id)->lockForUpdate()->first();
            $h = Hadiah::where('aktif', true)->where('stok', '>', 0)->findOrFail($id);
            if ($h->poin > self::poin($k->id)) {
                throw ValidationException::withMessages(['poin' => 'Poin Anda belum cukup.']);
            }
            $x = TukarHadiah::create(['hadiah_id' => $h->id, 'karyawan_id' => $k->id, 'poin' => $h->poin, 'status' => 'diajukan']);
            AlurPengajuan::mulai('tukar_hadiah', $x);

            return $x;
        });

        return redirect("/saya/pengajuan/tukar_hadiah/{$x->id}")->with('ok', 'Penukaran dikirim.');
    }

    // ---- Suasana hati ----

    public function suasana(Request $r)
    {
        $d = $r->validate(['nilai' => 'required|integer|between:1,5', 'catatan' => 'nullable|string|max:190']);
        SuasanaHati::updateOrCreate(['karyawan_id' => $this->k()->id, 'tanggal' => today()->toDateString()], $d);

        return back()->with('ok', 'Terima kasih. HR hanya melihat rata-rata tim, bukan nama Anda.');
    }

    // ---- Survei ----

    private function survei(int $id): Survei
    {
        return Survei::where('status', 'dibuka')->where('mulai', '<=', today()->toDateString())->where('selesai', '>=', today()->toDateString())->findOrFail($id);
    }

    public function isiSurvei(int $id)
    {
        return view('saya.survei', ['s' => $this->survei($id), 'sudah' => IkutSurvei::where(['survei_id' => $id, 'karyawan_id' => $this->k()->id])->exists()]);
    }

    public function kirimSurvei(Request $r, int $id)
    {
        $s = $this->survei($id);
        $k = $this->k();
        $jawab = [];
        foreach ($s->pertanyaan as $i => $p) {
            $v = $r->input("j.{$i}");
            if (blank($v) && $p['jenis'] !== 'teks') {
                throw ValidationException::withMessages(["j.{$i}" => 'Jawab dulu: '.$p['tanya']]);
            }
            $sah = match ($p['jenis']) {
                'skala' => in_array((string) $v, ['1', '2', '3', '4', '5'], true), 'nps' => ctype_digit((string) $v) && $v <= 10, 'pilihan' => in_array($v, $p['pilihan'] ?? [], true), default => ! is_array($v)
            };
            if (! $sah) {
                throw ValidationException::withMessages(["j.{$i}" => 'Jawaban tidak dikenal.']);
            }
            $jawab[] = in_array($p['jenis'], ['skala', 'nps'], true) ? (int) $v : mb_substr((string) $v, 0, 3000);
        }
        DB::transaction(function () use ($s, $k, $jawab) {
            $x = IkutSurvei::firstOrCreate(['survei_id' => $s->id, 'karyawan_id' => $k->id]);
            if (! $x->wasRecentlyCreated) {
                throw ValidationException::withMessages(['j' => 'Anda sudah mengisi survei ini.']);
            }
            // Survei anonim: tidak ada nama, departemen, atau jam pengisian pada jawaban.
            $j = new JawabanSurvei(['survei_id' => $s->id, 'departemen_id' => $s->anonim ? null : $k->departemen_id, 'karyawan_id' => $s->anonim ? null : $k->id, 'jawaban' => $jawab]);
            if ($s->anonim) {
                $j->id = random_int(1_000_000, 2 ** 52); // urutan nomor tidak boleh bisa dicocokkan dengan urutan pengisi
                $j->timestamps = false;
                $j->created_at = $j->updated_at = $s->mulai->startOfDay();
                $x->timestamps = false;
                $x->forceFill(['created_at' => $s->mulai->startOfDay(), 'updated_at' => $s->mulai->startOfDay()])->save();
            }
            $j->save();
        });

        return redirect('/saya')->with('ok', 'Terima kasih, jawaban Anda sudah masuk.');
    }

    // ---- Tiket HR ----

    public function tiket()
    {
        return view('saya.tiket', ['daftar' => Tiket::where('karyawan_id', $this->k()->id)->latest('id')->paginate(20)]);
    }

    public function buatTiket(Request $r)
    {
        $d = $r->validate(['kategori' => 'required|in:gaji,cuti,bpjs,dokumen,fasilitas,it,lainnya', 'judul' => 'required|string|max:190', 'isi' => 'required|string|max:10000', 'lampiran' => 'nullable|file|max:10240|mimes:pdf,jpg,jpeg,png,webp,doc,docx,xls,xlsx']);
        $t = Tiket::create([...$d, 'lampiran' => $r->file('lampiran')?->store('unggahan/tiket', 'local'), 'karyawan_id' => $this->k()->id, 'nomor' => TugasHarian::nomorTiket(), 'prioritas' => 'sedang', 'status' => 'baru']);
        Pemberitahuan::kePengelola('keterlibatan', "Tiket baru {$t->nomor}", $t->judul, "/tiket/{$t->id}", $this->k()->perusahaan_id);
        Otomasi::picu('tiket.baru', ['id' => $t->id, 'karyawan_id' => $t->karyawan_id, 'kategori' => $t->kategori]);

        return redirect("/saya/tiket/{$t->id}")->with('ok', "Tiket {$t->nomor} terkirim.");
    }

    public function lihatTiket(int $id)
    {
        $t = Tiket::with('petugas')->where('karyawan_id', $this->k()->id)->findOrFail($id);

        return view('saya.tiket-lihat', ['t' => $t, 'balasan' => BalasanTiket::with('user')->where('tiket_id', $id)->where('internal', false)->oldest('id')->get()]);
    }

    public function balasTiket(Request $r, int $id)
    {
        $t = Tiket::where('karyawan_id', $this->k()->id)->findOrFail($id);
        if ($r->filled('nilai')) {
            abort_unless($t->status === 'selesai', 422);
            $t->update($r->validate(['nilai' => 'required|integer|between:1,5']));

            return back()->with('ok', 'Terima kasih atas penilaiannya.');
        }
        $d = $r->validate(['isi' => 'required|string|max:10000']);
        BalasanTiket::create(['tiket_id' => $t->id, 'user_id' => $this->u()->id, 'isi' => $d['isi'], 'internal' => false]);
        if ($t->status === 'selesai') {
            $t->update(['status' => 'dikerjakan', 'selesai_pada' => null]);
        }
        $t->petugas ? Pemberitahuan::kirim($t->petugas, "Balasan di tiket {$t->nomor}", Str::limit($d['isi'], 100), "/tiket/{$t->id}") : Pemberitahuan::kePengelola('keterlibatan', "Balasan di tiket {$t->nomor}", null, "/tiket/{$t->id}");

        return back();
    }

    // ---- Kursus ----

    public function kursus()
    {
        $k = $this->k();

        return view('saya.kursus', ['daftar' => Kursus::withCount('materi')->where('status', 'terbit')->orderByDesc('wajib')->orderBy('judul')->get(), 'maju' => KemajuanKursus::where('karyawan_id', $k->id)->get()->keyBy('kursus_id'),
            'pelatihan' => Pelatihan::where('status', '!=', 'batal')->where('mulai', '>=', today()->toDateString())->withCount('pesertaPelatihan')->orderBy('mulai')->limit(10)->get(), 'ikut' => PesertaPelatihan::where('karyawan_id', $k->id)->pluck('status', 'pelatihan_id')]);
    }

    public function daftarPelatihan(int $id)
    {
        DB::transaction(function () use ($id) {
            $p = Pelatihan::where('mulai', '>=', today()->toDateString())->lockForUpdate()->findOrFail($id);
            if ($p->kuota && $p->pesertaPelatihan()->count() >= $p->kuota) {
                throw ValidationException::withMessages(['pelatihan' => 'Kuota pelatihan ini sudah penuh.']);
            }
            PesertaPelatihan::firstOrCreate(['pelatihan_id' => $id, 'karyawan_id' => $this->k()->id], ['status' => 'terdaftar']);
        });

        return back()->with('ok', 'Anda sudah terdaftar.');
    }

    private function maju(Kursus $c): KemajuanKursus
    {
        return KemajuanKursus::firstOrCreate(['kursus_id' => $c->id, 'karyawan_id' => $this->k()->id], ['materi_selesai' => [], 'percobaan' => 0]);
    }

    public function lihatKursus(Request $r, int $id)
    {
        $c = Kursus::with(['materi' => fn ($q) => $q->orderBy('urutan')->orderBy('id')])->where('status', 'terbit')->findOrFail($id);
        $m = $this->maju($c);
        $mat = $c->materi->firstWhere('id', (int) $r->query('materi')) ?? $c->materi->first(fn ($x) => ! in_array($x->id, $m->materi_selesai ?? [])) ?? $c->materi->first();

        return view('saya.kursus-lihat', ['c' => $c, 'm' => $m, 'mat' => $mat, 'kuis' => $r->boolean('kuis') && $this->materiTuntas($c, $m)]);
    }

    private function materiTuntas(Kursus $c, KemajuanKursus $m): bool
    {
        return $c->materi->pluck('id')->diff($m->materi_selesai ?? [])->isEmpty();
    }

    public function selesaiMateri(int $id, int $materi)
    {
        $c = Kursus::with('materi')->where('status', 'terbit')->findOrFail($id);
        abort_unless($c->materi->contains('id', $materi), 404);
        $m = $this->maju($c);
        $m->update(['materi_selesai' => array_values(array_unique([...($m->materi_selesai ?? []), $materi]))]);
        if ($this->materiTuntas($c, $m) && ! $c->soal && ! $m->lulus_pada) {
            $this->luluskan($c, $m, 100);
        }

        return redirect("/saya/kursus/{$id}".($this->materiTuntas($c, $m) && $c->soal && ! $m->lulus_pada ? '?kuis=1' : ''));
    }

    private function luluskan(Kursus $c, KemajuanKursus $m, float $nilai): void
    {
        $m->update(['nilai' => $nilai, 'lulus_pada' => now(), 'nomor_sertifikat' => 'KUR-'.now()->format('Ym').'-'.str_pad((string) $m->id, 5, '0', STR_PAD_LEFT)]);
        Sertifikat::create(['karyawan_id' => $m->karyawan_id, 'nama' => $c->judul, 'nomor' => $m->nomor_sertifikat, 'penerbit' => $this->k()->perusahaan->nama, 'terbit' => today(), 'kedaluwarsa' => $c->masa_berlaku_bulan ? today()->addMonths($c->masa_berlaku_bulan) : null]);
    }

    public function jawabKuis(Request $r, int $id)
    {
        $c = Kursus::with('materi')->where('status', 'terbit')->findOrFail($id);
        $m = $this->maju($c);
        abort_unless($this->materiTuntas($c, $m) && $c->soal, 422);
        abort_if($m->lulus_pada, 422, 'Anda sudah lulus kursus ini.');
        $nilai = self::nilaiSoal($c->soal, (array) $r->input('j', []));
        $m->update(['percobaan' => $m->percobaan + 1, 'nilai' => max($nilai, (float) $m->nilai)]);
        if ($nilai >= $c->nilai_lulus) {
            $this->luluskan($c, $m, $nilai);

            return redirect("/saya/kursus/{$id}")->with('ok', 'Selamat, Anda lulus dengan nilai '.angka($nilai).'.');
        }

        return redirect("/saya/kursus/{$id}?kuis=1")->with('gagal', 'Nilai Anda '.angka($nilai).". Perlu {$c->nilai_lulus} untuk lulus. Coba lagi.");
    }

    public static function nilaiSoal(array $soal, array $jawab): float
    {
        $dinilai = array_filter($soal, fn ($s) => (int) ($s['kunci'] ?? 0) > 0);
        $benar = count(array_filter(array_keys($dinilai), fn ($i) => (int) ($jawab[$i] ?? 0) === (int) $dinilai[$i]['kunci']));

        return $dinilai ? round($benar / count($dinilai) * 100, 2) : 100;
    }

    public function sertifikatKursus(int $id)
    {
        $m = KemajuanKursus::with('kursus', 'karyawan.perusahaan')->where('karyawan_id', $this->k()->id)->where('kursus_id', $id)->whereNotNull('lulus_pada')->firstOrFail();

        return Pdf::loadView('pdf.sertifikat', ['m' => $m])->setPaper('a4', 'landscape')->stream("sertifikat-{$m->nomor_sertifikat}.pdf");
    }

    // ---- Kinerja ----

    public function kinerja()
    {
        $k = $this->k();

        return view('saya.kinerja', ['k' => $k, 'kpi' => Kpi::with('siklusKinerja')->where('karyawan_id', $k->id)->latest('id')->get(), 'tujuan' => Tujuan::with('hasilKunci')->where('karyawan_id', $k->id)->latest('id')->get(),
            'hasil' => HasilKinerja::with('siklusKinerja')->where('karyawan_id', $k->id)->where('terbit', true)->latest('id')->get(), 'kembang' => Pengembangan::with('kompetensi')->where('karyawan_id', $k->id)->latest('id')->get(), 'obrolan' => Obrolan11::with('atasan')->where('karyawan_id', $k->id)->latest('waktu')->limit(10)->get()]);
    }

    public function catatKemajuan(Request $r)
    {
        $k = $this->k();
        $d = $r->validate(['jenis' => 'required|in:kpi,hasil_kunci,pengembangan', 'id' => 'required|integer', 'nilai' => 'required|numeric|min:0|max:999999999']);
        match ($d['jenis']) {
            'kpi' => Kpi::where('karyawan_id', $k->id)->where('status', 'berjalan')->whereDoesntHave('siklusKinerja', fn ($q) => $q->whereIn('status', ['kalibrasi', 'selesai']))->findOrFail($d['id'])->update(['realisasi' => $d['nilai']]),
            'hasil_kunci' => HasilKunci::whereHas('tujuan', fn ($q) => $q->where('karyawan_id', $k->id))->findOrFail($d['id'])->update(['sekarang' => $d['nilai']]),
            'pengembangan' => Pengembangan::where('karyawan_id', $k->id)->findOrFail($d['id'])->update(['kemajuan' => min(100, (int) $d['nilai'])]),
        };

        return back()->with('ok', 'Kemajuan dicatat.');
    }

    public function penilaian()
    {
        return view('saya.penilaian', ['daftar' => Penilaian::with('karyawan.jabatan', 'siklusKinerja')->where('penilai_id', $this->k()->id)->whereHas('siklusKinerja', fn ($q) => $q->where('status', 'berjalan'))->orderBy('status', 'desc')->get()]);
    }

    public function isiPenilaian(Request $r, int $id)
    {
        $p = Penilaian::with('siklusKinerja', 'karyawan.jabatan')->where('penilai_id', $this->k()->id)->findOrFail($id);
        abort_unless($p->siklusKinerja->status === 'berjalan', 422, 'Masa penilaian sudah ditutup.');
        $tanya = $p->siklusKinerja->pertanyaan ?: [['tanya' => 'Hasil kerja sesuai harapan'], ['tanya' => 'Bekerja sama dengan baik'], ['tanya' => 'Berkomunikasi dengan jelas'], ['tanya' => 'Bertanggung jawab atas tugasnya']];
        if ($r->isMethod('get')) {
            return view('saya.penilaian-isi', ['p' => $p, 'tanya' => $tanya, 'kpi' => Kpi::where('karyawan_id', $p->karyawan_id)->where('siklus_kinerja_id', $p->siklus_kinerja_id)->get()]);
        }
        $d = $r->validate(['j' => 'required|array|size:'.count($tanya), 'j.*' => 'required|integer|between:1,5', 'kekuatan' => 'nullable|string|max:3000', 'perbaikan' => 'nullable|string|max:3000'], ['j.size' => 'Jawab semua pertanyaan dulu.', 'j.required' => 'Jawab semua pertanyaan dulu.']);
        $p->update(['jawaban' => array_values($d['j']), 'nilai' => round(array_sum($d['j']) / count($tanya), 2), 'kekuatan' => $d['kekuatan'] ?? null, 'perbaikan' => $d['perbaikan'] ?? null, 'status' => 'selesai']);

        return redirect('/saya/penilaian')->with('ok', 'Penilaian untuk '.$p->karyawan->nama.' tersimpan.');
    }

    // ---- Lowongan internal, tugas, ruang, K3 ----

    public function lowongan()
    {
        $k = $this->k();

        return view('saya.lowongan', ['daftar' => Lowongan::with('departemen')->where('status', 'tayang')->where(fn ($q) => $q->whereNull('tutup')->orWhere('tutup', '>=', today()->toDateString()))->latest('id')->get(), 'minat' => MinatInternal::where('karyawan_id', $k->id)->pluck('status', 'lowongan_id')]);
    }

    public function minat(Request $r, int $id)
    {
        Lowongan::where('status', 'tayang')->findOrFail($id);
        if (MinatInternal::where(['karyawan_id' => $this->k()->id, 'lowongan_id' => $id])->whereIn('status', ['diajukan', 'disetujui'])->exists()) {
            return back()->with('gagal', 'Anda sudah melamar lowongan ini.');
        }
        $x = MinatInternal::create(['karyawan_id' => $this->k()->id, 'lowongan_id' => $id, 'pesan' => $r->validate(['pesan' => 'nullable|string|max:2000'])['pesan'] ?? null, 'status' => 'diajukan']);
        AlurPengajuan::mulai('minat_internal', $x);

        return back()->with('ok', 'Lamaran internal dikirim.');
    }

    public function tugas(Request $r)
    {
        return view('saya.tugas', ['daftar' => Tugas::with('proyek')->where('karyawan_id', $this->k()->id)->where(fn ($q) => $q->where('status', '!=', 'selesai')->orWhere('updated_at', '>=', now()->subDays(14)))->orderByRaw('tenggat is null')->orderBy('tenggat')->get()]);
    }

    public function ubahTugas(Request $r, int $id)
    {
        Tugas::where('karyawan_id', $this->k()->id)->findOrFail($id)->update($r->validate(['status' => 'required|in:rencana,dikerjakan,ditinjau,selesai']));

        return back()->with('ok', 'Status tugas diubah.');
    }

    public function ruang(Request $r)
    {
        $tgl = rescue(fn () => Carbon::parse($r->query('tanggal') ?: today()), today(), false);
        $k = $this->k();
        $ruang = Ruang::with('lokasi')->where('aktif', true)->where(fn ($q) => $q->whereNull('lokasi_id')->orWhereHas('lokasi', fn ($w) => $w->where('perusahaan_id', $k->perusahaan_id)))->orderBy('nama')->get();

        return view('saya.ruang', ['tgl' => $tgl, 'ruang' => $ruang, 'pesan' => PesanRuang::with('karyawan')->whereIn('ruang_id', $ruang->pluck('id'))->where('status', 'dipesan')->whereBetween('mulai', [$tgl->copy()->startOfDay(), $tgl->copy()->endOfDay()])->orderBy('mulai')->get()->groupBy('ruang_id')]);
    }

    public function pesanRuang(Request $r)
    {
        $d = $r->validate(['ruang_id' => 'required|exists:ruang,id', 'tanggal' => 'required|date|after_or_equal:today', 'mulai' => 'required|date_format:H:i', 'selesai' => 'required|date_format:H:i|after:mulai', 'keperluan' => 'required|string|max:190', 'peserta' => 'required|integer|min:1|max:1000']);
        $x = new PesanRuang(['ruang_id' => $d['ruang_id'], 'karyawan_id' => $this->k()->id, 'mulai' => "{$d['tanggal']} {$d['mulai']}", 'selesai' => "{$d['tanggal']} {$d['selesai']}", 'keperluan' => $d['keperluan'], 'peserta' => $d['peserta'], 'status' => 'dipesan']);
        DB::transaction(function () use ($x) {
            Ruang::whereKey($x->ruang_id)->lockForUpdate()->first();
            Pengait::sebelumSimpan('pesan_ruang', $x);
            $x->save();
        });

        return redirect('/saya/ruang?tanggal='.$d['tanggal'])->with('ok', 'Ruang sudah dipesan.');
    }

    public function batalRuang(int $id)
    {
        PesanRuang::where('karyawan_id', $this->k()->id)->findOrFail($id)->update(['status' => 'batal']);

        return back()->with('ok', 'Pemesanan dibatalkan.');
    }

    public function insiden()
    {
        return view('saya.insiden');
    }

    public function laporInsiden(Request $r)
    {
        $d = $r->validate(['waktu' => 'required|date|before_or_equal:now', 'jenis' => 'required|in:nyaris_celaka,kecelakaan,penyakit,kondisi_bahaya', 'tingkat' => 'required|in:ringan,sedang,berat,fatal', 'tempat' => 'required|string|max:190', 'uraian' => 'required|string|max:5000', 'foto' => 'nullable|image|max:8192|mimes:jpg,jpeg,png,webp']);
        $x = InsidenK3::create([...$d, 'foto' => $r->file('foto')?->store('unggahan/insiden_k3', 'local'), 'karyawan_id' => $this->k()->id, 'status' => 'dilaporkan']);
        Pemberitahuan::kePengelola('operasional', 'Laporan K3: '.$d['tempat'], Str::limit($d['uraian'], 120), "/m/insiden_k3/{$x->id}", $this->k()->perusahaan_id);

        return redirect('/saya')->with('ok', 'Laporan K3 terkirim. Terima kasih sudah melapor.');
    }

    // ---- Laporan pelanggaran anonim (tanpa masuk) ----

    public function lapor()
    {
        return view('publik.lapor');
    }

    public function kirimLapor(Request $r)
    {
        $d = $r->validate(['kategori' => 'required|in:kecurangan,pelecehan,diskriminasi,keselamatan,pencurian,lainnya', 'isi' => 'required|string|min:20|max:20000', 'lokasi' => 'nullable|string|max:190', 'waktu_kejadian' => 'nullable|string|max:190'], ['isi.min' => 'Ceritakan sedikit lebih rinci supaya bisa ditindaklanjuti.'], ['isi' => 'cerita']);
        if (! RateLimiter::attempt('lapor:'.hash('sha256', $r->ip().config('app.key')), 5, fn () => true, 3600)) {
            return back()->with('gagal', 'Terlalu banyak laporan dari jaringan ini. Coba lagi satu jam lagi.');
        }
        $kode = 'LP-'.strtoupper(Str::random(8));
        $sandi = strtoupper(Str::random(4).'-'.Str::random(4).'-'.Str::random(4));
        LaporanPelanggaran::create([...$d, 'kode' => $kode, 'sandi' => Hash::make($sandi), 'status' => 'diterima']);
        Pemberitahuan::kePengelola('pelanggaran', 'Laporan pelanggaran baru', null, '/pelanggaran');

        return view('publik.lapor-terkirim', ['kode' => $kode, 'sandi' => $sandi]);
    }

    private function bukaLaporan(Request $r): LaporanPelanggaran
    {
        $d = $r->validate(['kode' => 'required|string|max:30', 'sandi' => 'required|string|max:30']);
        $kunci = 'pantau:'.hash('sha256', $r->ip().config('app.key'));
        if (RateLimiter::tooManyAttempts($kunci, 10)) {
            throw ValidationException::withMessages(['kode' => 'Terlalu banyak percobaan. Coba lagi nanti.']);
        }
        $l = LaporanPelanggaran::where('kode', strtoupper(trim($d['kode'])))->first();
        if (! $l || ! Hash::check(strtoupper(trim($d['sandi'])), $l->sandi)) {
            RateLimiter::hit($kunci, 900);
            throw ValidationException::withMessages(['kode' => 'Kode atau sandi laporan salah.']);
        }

        return $l;
    }

    public function pantau()
    {
        return view('publik.pantau', ['l' => null]);
    }

    public function lihatPantau(Request $r)
    {
        $l = $this->bukaLaporan($r);
        if ($r->filled('isi')) {
            PesanLaporan::create(['laporan_pelanggaran_id' => $l->id, 'dari_pelapor' => true, 'isi' => $r->validate(['isi' => 'string|max:10000'])['isi']]);
            Pemberitahuan::kePengelola('pelanggaran', "Pesan baru di laporan {$l->kode}", null, "/pelanggaran/{$l->id}");
        }

        return view('publik.pantau', ['l' => $l, 'pesan' => PesanLaporan::where('laporan_pelanggaran_id', $l->id)->oldest('id')->get(), 'sandi' => $r->input('sandi')]);
    }
}
