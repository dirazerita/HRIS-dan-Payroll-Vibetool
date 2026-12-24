<?php

namespace App\Http\Controllers;

use App\Layanan\AlurPengajuan;
use App\Layanan\BacaStruk;
use App\Layanan\Kehadiran;
use App\Layanan\Pemberitahuan;
use App\Layanan\PengelolaCuti;
use App\Layanan\SetelahDisetujui;
use App\Layanan\SiarPengumuman;
use App\Models\Absensi;
use App\Models\Artikel;
use App\Models\Aset;
use App\Models\BuktiPotong;
use App\Models\Cuti;
use App\Models\DaftarTugasButir;
use App\Models\Dasar;
use App\Models\Formulir;
use App\Models\HariLibur;
use App\Models\IkutSurvei;
use App\Models\IsianFormulir;
use App\Models\Jadwal;
use App\Models\JejakLokasi;
use App\Models\JenisCuti;
use App\Models\Karyawan;
use App\Models\KemajuanKursus;
use App\Models\Kunjungan;
use App\Models\Kursus;
use App\Models\Pengaturan;
use App\Models\Penilaian;
use App\Models\PerjalananDinas;
use App\Models\Persetujuan;
use App\Models\PerubahanData;
use App\Models\SetujuArtikel;
use App\Models\ShiftTerbuka;
use App\Models\ShiftTerbukaAmbil;
use App\Models\SlipGaji;
use App\Models\SuasanaHati;
use App\Models\Survei;
use App\Models\TukarShift;
use App\Models\User;
use App\Modul\Kolom;
use App\Modul\Modul;
use App\Modul\Pengait;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Halaman karyawan: absen, pengajuan, slip, dan data diri. */
class SayaController extends Controller
{
    /** Jenis yang bisa diajukan karyawan sendiri lewat formulir umum. */
    public const AJUKAN = ['cuti', 'koreksi_absen', 'lembur', 'tukar_shift', 'lembar_waktu', 'klaim', 'pinjaman', 'gaji_di_muka', 'perjalanan_dinas', 'permintaan_tk', 'pengunduran_diri'];

    private function k(): Karyawan
    {
        return $this->u()->karyawan ?? abort(403, 'Akun ini tidak terhubung ke data karyawan.');
    }

    public function beranda()
    {
        $u = $this->u();
        if (! $u->karyawan_id) {
            return $u->pengelola() ? redirect('/') : abort(403, 'Akun ini belum terhubung ke data karyawan. Hubungi HR.');
        }
        $k = $this->k()->load('polaKerja', 'perusahaan', 'lokasi', 'jabatan');
        $kini = today()->toDateString();

        return view('saya.beranda', ['k' => $k, 'jadwal' => Kehadiran::jadwal($k, $kini), 'absen' => self::absenBerjalan($k),
            'saldo' => JenisCuti::where('potong_saldo', true)->where('aktif', true)->orderBy('id')->get()->filter(fn ($j) => ! $j->jenis_kelamin || $j->jenis_kelamin === $k->jenis_kelamin)->map(fn ($j) => [$j, PengelolaCuti::saldo($k, $j)]),
            'pengumuman' => SiarPengumuman::untuk($k)->limit(3)->get(), 'rekan' => $this->rekanCuti($k), 'suasana' => SuasanaHati::where('karyawan_id', $k->id)->where('tanggal', $kini)->first(),
            'kerjaan' => $this->kerjaan($k), 'atur' => self::aturAbsen($k), 'tukar' => TukarShift::with('karyawan')->where('dengan_id', $k->id)->where('setuju_rekan', false)->where('status', 'diajukan')->get()]);
    }

    /** Absen terbuka (termasuk shift malam kemarin), atau absen hari ini. */
    public static function absenBerjalan(Karyawan $k): ?Absensi
    {
        return Absensi::where('karyawan_id', $k->id)->whereNotNull('masuk')->whereNull('pulang')->where('masuk', '>=', now()->subHours(20))->latest('masuk')->first()
            ?? Absensi::where('karyawan_id', $k->id)->where('tanggal', today()->toDateString())->first();
    }

    public static function aturAbsen(Karyawan $k): array
    {
        $wajah = Pengaturan::ambil('absen_wajah') !== 'mati';

        return ['foto' => Pengaturan::nyala('absen_foto') || $wajah, 'cekWajah' => $wajah && $k->sidik_wajah !== null, 'wajahAktif' => $wajah, 'zona' => $k->lokasi?->zona ?? config('app.timezone'), 'lacak' => Pengaturan::nyala('lacak_lokasi')];
    }

    private function rekanCuti(Karyawan $k)
    {
        return Cuti::with('karyawan')->where('status', 'disetujui')->where('mulai', '<=', today()->addDays(7)->toDateString())->where('selesai', '>=', today()->toDateString())
            ->whereHas('karyawan', fn ($q) => $q->where('departemen_id', $k->departemen_id)->where('perusahaan_id', $k->perusahaan_id)->where('karyawan.id', '!=', $k->id))->orderBy('mulai')->limit(6)->get();
    }

    /** Hal yang menunggu karyawan ini. */
    private function kerjaan(Karyawan $k): array
    {
        $h = [];
        $n = Penilaian::where('penilai_id', $k->id)->where('status', 'menunggu')->whereHas('siklusKinerja', fn ($q) => $q->where('status', 'berjalan'))->count();
        $n && $h[] = ['/saya/penilaian', "{$n} penilaian kinerja belum diisi"];
        foreach ($k->surat()->where('status', 'terbit')->get() as $s) {
            $h[] = ["/saya/surat/{$s->id}", "{$s->judul} menunggu tanda tangan Anda"];
        }
        foreach (DaftarTugasButir::whereHas('daftarTugas', fn ($q) => $q->where('karyawan_id', $k->id)->where('status', 'berjalan'))->where('penanggung_jawab', 'karyawan')->where('selesai', false)->limit(5)->get() as $b) {
            $h[] = ['/saya/orientasi', $b->judul];
        }
        foreach (Artikel::where('terbit', true)->where('wajib_setuju', true)->get() as $a) {
            if (! SetujuArtikel::where(['artikel_id' => $a->id, 'karyawan_id' => $k->id, 'versi' => $a->versi])->exists()) {
                $h[] = ["/saya/kebijakan/{$a->id}", "Baca dan setujui: {$a->judul}"];
            }
        }
        foreach (Survei::where('status', 'dibuka')->where('mulai', '<=', today()->toDateString())->where('selesai', '>=', today()->toDateString())->get() as $s) {
            if (! IkutSurvei::where(['survei_id' => $s->id, 'karyawan_id' => $k->id])->exists()) {
                $h[] = ["/saya/survei/{$s->id}", "Isi survei: {$s->judul}"];
            }
        }
        foreach (Kursus::where('status', 'terbit')->where('wajib', true)->get() as $c) {
            if (! KemajuanKursus::where(['kursus_id' => $c->id, 'karyawan_id' => $k->id])->whereNotNull('lulus_pada')->exists()) {
                $h[] = ["/saya/kursus/{$c->id}", "Selesaikan kursus: {$c->judul}"];
            }
        }

        return $h;
    }

    // ---- Absen ----

    public static function terimaAbsen(Karyawan $k, Request $r, string $sumber): Absensi
    {
        $d = $r->validate(['jenis' => 'required|in:masuk,pulang', 'mode' => 'nullable|in:kantor,rumah,dinas', 'waktu' => 'nullable|date', 'luring' => 'nullable|boolean', 'kunci_unik' => 'nullable|string|max:80', 'foto' => 'nullable|string|max:1500000',
            'lintang' => 'nullable|numeric|between:-90,90', 'bujur' => 'nullable|numeric|between:-180,180', 'akurasi' => 'nullable|numeric|min:0', 'palsu' => 'nullable|boolean', 'sidik' => 'nullable|array|size:128', 'sidik.*' => 'numeric|between:-5,5']);
        $waktu = now();
        if (! empty($d['luring'])) {
            $waktu = Carbon::parse($d['waktu'] ?? 'now')->setTimezone(config('app.timezone'));
            if ($waktu->gt(now()->addMinutes(2)) || $waktu->lt(now()->subHours(72))) {
                throw ValidationException::withMessages(['waktu' => 'Absen luring hanya diterima untuk 3 hari terakhir. Ajukan koreksi absen.']);
            }
        }
        $wajibFoto = self::aturAbsen($k)['foto'];
        $foto = null;
        if (! empty($d['foto'])) {
            $foto = self::simpanFoto($d['foto'], "absen/{$k->id}");
        } elseif ($wajibFoto) {
            throw ValidationException::withMessages(['foto' => 'Foto wajib diambil saat absen.']);
        }
        $skor = null;
        if (! empty($d['sidik']) && $k->sidik_wajah) {
            $skor = self::jarakWajah($k->sidik_wajah, $d['sidik']);
        }
        try {
            return Kehadiran::catat($k, $d['jenis'], $waktu, ['sumber' => $sumber, 'mode' => $d['mode'] ?? 'kantor', 'lintang' => $d['lintang'] ?? null, 'bujur' => $d['bujur'] ?? null, 'akurasi' => $d['akurasi'] ?? null, 'palsu' => ! empty($d['palsu']),
                'luring' => ! empty($d['luring']), 'foto' => $foto, 'skor_wajah' => $skor, 'ip' => empty($d['luring']) ? $r->ip() : null, 'kunci_unik' => empty($d['kunci_unik']) ? null : "k{$k->id}-".$d['kunci_unik']]);
        } catch (\Throwable $e) {
            $foto && Storage::disk('local')->delete($foto);
            throw $e;
        }
    }

    public static function jarakWajah(array $a, array $b): float
    {
        return round(sqrt(array_sum(array_map(fn ($x, $y) => ($x - $y) ** 2, $a, $b))), 4);
    }

    /** Gambar data URL dibaca ulang lewat GD, supaya isi selain piksel tidak ikut tersimpan. */
    public static function simpanFoto(string $dataUrl, string $folder): string
    {
        $isi = preg_match('~^data:image/(jpeg|png|webp);base64,~', $dataUrl) ? base64_decode(substr($dataUrl, strpos($dataUrl, ',') + 1), true) : false;
        $ukuran = $isi ? @getimagesizefromstring($isi) : false;
        $g = $ukuran && $ukuran[0] <= 4000 && $ukuran[1] <= 4000 ? @imagecreatefromstring($isi) : false;
        if (! $g) {
            throw ValidationException::withMessages(['foto' => 'Foto tidak bisa dibaca. Ambil ulang.']);
        }
        ob_start();
        imagejpeg($g, null, 75);
        $jalur = trim($folder, '/').'/'.now()->format('Ymd-His').'-'.Str::random(12).'.jpg';
        Storage::disk('local')->put($jalur, ob_get_clean());

        return $jalur;
    }

    public function absen(Request $r)
    {
        $a = self::terimaAbsen($this->k(), $r, 'web');
        $pulang = $r->input('jenis') === 'pulang';

        return response()->json(['pesan' => ($pulang ? 'Absen pulang tercatat pukul '.jam($a->pulang) : 'Absen masuk tercatat pukul '.jam($a->masuk)).'.', 'telat' => $a->telat_menit, 'tanda' => array_map(fn ($t) => Kehadiran::kalimatTanda($t, $a->masuk_jarak, $a->lokasi), $a->tanda ?? [])]);
    }

    public function wajah()
    {
        abort_if(Pengaturan::ambil('absen_wajah') === 'mati', 404);

        return view('saya.wajah', ['k' => $this->k()]);
    }

    public function daftarWajah(Request $r)
    {
        abort_if(Pengaturan::ambil('absen_wajah') === 'mati', 404);
        $k = $this->k();
        if ($k->sidik_wajah) {
            throw ValidationException::withMessages(['sidik' => 'Wajah sudah didaftarkan. Minta HR menghapusnya dulu bila perlu mendaftar ulang.']);
        }
        $d = $r->validate(['sidik' => 'required|array|size:128', 'sidik.*' => 'numeric|between:-5,5', 'setuju' => 'accepted'], ['setuju.accepted' => 'Centang persetujuan penggunaan data wajah dulu.']);
        $k->update(['sidik_wajah' => array_map(fn ($x) => round((float) $x, 5), $d['sidik']), 'izin_biometrik' => now()]);

        return response()->json(['pesan' => 'Wajah sudah didaftarkan.']);
    }

    /** Karyawan bisa menarik persetujuan data wajahnya kapan saja. */
    public function cabutWajah()
    {
        $this->k()->update(['sidik_wajah' => null, 'izin_biometrik' => null]);

        return redirect('/saya/profil')->with('ok', 'Data wajah Anda sudah dihapus.');
    }

    public function jejak(Request $r)
    {
        abort_unless(Pengaturan::nyala('lacak_lokasi'), 404);
        $k = $this->k();
        $d = $r->validate(['titik' => 'required|array|max:200', 'titik.*.lintang' => 'required|numeric|between:-90,90', 'titik.*.bujur' => 'required|numeric|between:-180,180', 'titik.*.waktu' => 'nullable|date', 'titik.*.akurasi' => 'nullable|numeric']);
        $a = self::absenBerjalan($k);
        abort_unless($a?->masuk && ! $a->pulang, 422, 'Lokasi hanya dicatat selama jam kerja, setelah absen masuk.');
        foreach ($d['titik'] as $t) {
            $w = Carbon::parse($t['waktu'] ?? 'now')->setTimezone(config('app.timezone'));
            if ($w->betweenIncluded($a->masuk, now()->addMinute())) {
                JejakLokasi::create(['karyawan_id' => $k->id, 'waktu' => $w, 'lintang' => $t['lintang'], 'bujur' => $t['bujur'], 'akurasi' => $t['akurasi'] ?? null]);
            }
        }

        return response()->json(['ok' => true]);
    }

    public function kehadiran(Request $r)
    {
        $k = $this->k();
        $bulan = rescue(fn () => Carbon::parse($r->query('bulan', today()->format('Y-m')).'-01'), today()->startOfMonth(), false);

        return view('saya.kehadiran', ['k' => $k, 'bulan' => $bulan, 'r' => Kehadiran::rekap($k, $bulan, $bulan->copy()->endOfMonth()), 'terbuka' => ShiftTerbuka::with('shift', 'lokasi')->where('status', 'dibuka')->where('tanggal', '>=', today()->toDateString())->whereDoesntHave('shiftTerbukaAmbil', fn ($q) => $q->where('karyawan_id', $k->id))->where(fn ($q) => $q->whereNull('lokasi_id')->orWhereHas('lokasi', fn ($w) => $w->where('perusahaan_id', $k->perusahaan_id)))->orderBy('tanggal')->limit(10)->get()]);
    }

    public function ambilShift(int $id)
    {
        $k = $this->k();
        DB::transaction(function () use ($id, $k) {
            $s = ShiftTerbuka::with('lokasi')->lockForUpdate()->findOrFail($id);
            abort_if($s->lokasi && $s->lokasi->perusahaan_id !== $k->perusahaan_id, 404);
            $sudah = ShiftTerbukaAmbil::where('shift_terbuka_id', $id)->count();
            if ($s->status !== 'dibuka' || $sudah >= $s->kebutuhan) {
                throw ValidationException::withMessages(['shift' => 'Shift ini sudah terisi.']);
            }
            if (Cuti::where('karyawan_id', $k->id)->where('status', 'disetujui')->where('mulai', '<=', $s->tanggal->toDateString())->where('selesai', '>=', $s->tanggal->toDateString())->exists()) {
                throw ValidationException::withMessages(['shift' => 'Anda sedang cuti pada tanggal itu.']);
            }
            $j = Kehadiran::jadwal($k, $s->tanggal);
            if ($j['shift'] && ! $j['libur']) {
                throw ValidationException::withMessages(['shift' => 'Anda sudah punya jadwal kerja pada tanggal itu.']);
            }
            ShiftTerbukaAmbil::firstOrCreate(['shift_terbuka_id' => $id, 'karyawan_id' => $k->id]);
            Jadwal::updateOrCreate(['karyawan_id' => $k->id, 'tanggal' => $s->tanggal->toDateString()], ['shift_id' => $s->shift_id, 'libur' => false, 'catatan' => 'Shift terbuka']);
            if ($sudah + 1 >= $s->kebutuhan) {
                $s->update(['status' => 'penuh']);
            }
        });

        return back()->with('ok', 'Shift sudah masuk jadwal Anda.');
    }

    public function setujuTukar(Request $r, int $id)
    {
        $t = TukarShift::where('dengan_id', $this->k()->id)->where('status', 'diajukan')->findOrFail($id);
        if ($r->input('jawab') === 'tidak') {
            AlurPengajuan::batalkan('tukar_shift', $t);
            Pemberitahuan::kirim($t->karyawan, 'Tukar shift ditolak rekan', $this->k()->nama.' tidak bisa bertukar pada '.tgl($t->tanggal), "/saya/pengajuan/tukar_shift/{$t->id}");

            return back()->with('ok', 'Jawaban dikirim.');
        }
        $t->update(['setuju_rekan' => true]);

        return back()->with('ok', 'Anda setuju bertukar shift. Pengajuan diteruskan ke atasan.');
    }

    // ---- Kunjungan lapangan ----

    public function kunjungan()
    {
        return view('saya.kunjungan', ['daftar' => Kunjungan::where('karyawan_id', $this->k()->id)->latest('masuk')->paginate(20), 'buka' => Kunjungan::where('karyawan_id', $this->k()->id)->whereNull('pulang')->latest('masuk')->first()]);
    }

    public function simpanKunjungan(Request $r, ?int $id = null)
    {
        $k = $this->k();
        $d = $r->validate(['klien' => $id ? 'nullable' : 'required|string|max:190', 'alamat' => 'nullable|string|max:190', 'lintang' => 'required|numeric|between:-90,90', 'bujur' => 'required|numeric|between:-180,180', 'hasil' => $id ? 'required|string|max:5000' : 'nullable', 'foto' => 'nullable|image|max:8192|mimes:jpg,jpeg,png,webp'], ['lintang.required' => 'Lokasi belum terbaca. Izinkan akses lokasi lalu coba lagi.']);
        if ($id) {
            Kunjungan::where('karyawan_id', $k->id)->whereNull('pulang')->findOrFail($id)->update(['pulang' => now(), 'lintang_pulang' => $d['lintang'], 'bujur_pulang' => $d['bujur'], 'hasil' => $d['hasil']]);

            return back()->with('ok', 'Kunjungan selesai dicatat.');
        }
        Kunjungan::create(['karyawan_id' => $k->id, 'klien' => $d['klien'], 'alamat' => $d['alamat'] ?? null, 'masuk' => now(), 'lintang' => $d['lintang'], 'bujur' => $d['bujur'], 'foto' => $r->file('foto')?->store('unggahan/kunjungan', 'local')]);

        return back()->with('ok', 'Kunjungan dimulai.');
    }

    // ---- Pengajuan ----

    public function pengajuan(Request $r)
    {
        $k = $this->k();
        $baris = collect();
        foreach (AlurPengajuan::JENIS as $j => [$kelas, $nama]) {
            foreach ($kelas::where('karyawan_id', $k->id)->latest('id')->limit(40)->get() as $o) {
                $baris[] = [$j, $nama, $o, AlurPengajuan::ringkas($j, $o)];
            }
        }

        return view('saya.pengajuan', ['baris' => $baris->sortByDesc(fn ($x) => $x[2]->created_at)->take(60)->values(), 'formulir' => Formulir::where('aktif', true)->orderBy('nama')->get()]);
    }

    /** @return array<string,Kolom> */
    private static function kolomAjukan(Modul $m): array
    {
        return array_map(fn ($n) => $m->kolom[$n], array_combine($m->ess, $m->ess));
    }

    public function ajukan(Request $r, string $jenis)
    {
        abort_unless(in_array($jenis, self::AJUKAN, true), 404);
        $m = Modul::ambil($jenis);
        $k = $this->k();
        $x = $m->baru();
        foreach ($r->query() as $n => $v) {
            if (in_array($n, $m->ess, true) && is_string($v)) {
                $x->$n = $v;
            }
        }
        $info = match ($jenis) {
            'cuti' => JenisCuti::where('potong_saldo', true)->where('aktif', true)->get()->filter(fn ($j) => ! $j->jenis_kelamin || $j->jenis_kelamin === $k->jenis_kelamin)->map(fn ($j) => $j->nama.': sisa '.angka(PengelolaCuti::saldo($k, $j)['sisa']).' hari')->implode('. '),
            'gaji_di_muka' => 'Yang bisa diambil sekarang paling banyak '.rp(Pengait::sisaGajiDiMuka($k)).'.',
            default => $m->bantuan,
        };

        return view('saya.ajukan', ['m' => $m, 'x' => $x, 'kolom' => self::kolomAjukan($m), 'jenis' => $jenis, 'info' => $info]);
    }

    public static function simpanPengajuan(Karyawan $k, string $jenis, Request $r): Dasar
    {
        abort_unless(in_array($jenis, self::AJUKAN, true), 404);
        $m = Modul::ambil($jenis);
        $kolom = self::kolomAjukan($m);
        $d = $r->validate(array_map(fn (Kolom $c) => $c->aturan(null, $m->tabel()), $kolom), [], $m->label());
        $x = $m->baru();
        $x->karyawan_id = $k->id;
        foreach ($kolom as $n => $c) {
            if (in_array($c->tipe, ['berkas', 'gambar'], true)) {
                $x->$n = $r->file($n)?->store('unggahan/'.$m->tabel(), 'local');
            } elseif (array_key_exists($n, $d) || $c->tipe === 'ya') {
                $x->$n = $c->simpan($d[$n] ?? null);
            }
        }
        if ($jenis === 'tukar_shift') {
            $rekan = Karyawan::where('status', 'aktif')->where('perusahaan_id', $k->perusahaan_id)->find($x->dengan_id);
            if (! $rekan || $rekan->id === $k->id) {
                throw ValidationException::withMessages(['dengan_id' => 'Pilih rekan lain di perusahaan yang sama.']);
            }
        }
        DB::transaction(function () use ($jenis, $x) {
            Pengait::sebelumSimpan($jenis, $x);
            $x->save();
            Pengait::sesudahSimpan($jenis, $x, true);
            AlurPengajuan::mulai($jenis, $x);
        });
        if ($jenis === 'tukar_shift') {
            Pemberitahuan::kirim($x->dengan, $k->nama.' mengajak tukar shift', AlurPengajuan::ringkas($jenis, $x), '/saya', true);
        }

        return $x;
    }

    public function simpanAjukan(Request $r, string $jenis)
    {
        $x = self::simpanPengajuan($this->k(), $jenis, $r);

        return redirect("/saya/pengajuan/{$jenis}/{$x->id}")->with('ok', 'Pengajuan dikirim.');
    }

    /** Usulan isian klaim dari foto struk, bila HR sudah menyalakan AI. */
    public function bacaStruk(Request $r)
    {
        abort_unless(BacaStruk::nyala(), 404);
        $f = $r->validate(['struk' => 'required|image|max:10240|mimes:jpg,jpeg,png,webp'], ['struk.*' => 'Pembaca struk hanya menerima foto JPG, PNG, atau WEBP.'])['struk'];
        $g = @imagecreatefromstring((string) file_get_contents($f->getRealPath()));
        abort_unless($g, 422, 'Foto tidak bisa dibaca.');
        if (imagesx($g) > 1600) {
            $g = imagescale($g, 1600);
        }
        ob_start();
        imagejpeg($g, null, 85);
        $h = BacaStruk::baca(ob_get_clean());
        abort_unless($h, 422, 'Isi struk belum terbaca. Isi sendiri formulirnya.');

        return $h;
    }

    /** Alamat kalender pribadi untuk Google Calendar, Outlook, atau kalender HP. */
    public static function tautanIcal(User $u): string
    {
        return URL::signedRoute('ical', ['id' => $u->id, 'v' => substr(hash('sha256', $u->password), 0, 12)]);
    }

    public function ical(Request $r, int $id)
    {
        $u = User::with('karyawan')->where('aktif', true)->findOrFail($id);
        abort_unless(hash_equals(substr(hash('sha256', $u->password), 0, 12), (string) $r->query('v')) && $u->karyawan, 404);
        $k = $u->karyawan;
        $dari = today()->subMonths(2)->toDateString();
        $b = fn (string $t) => str_replace(['\\', ';', ',', "\r", "\n"], ['\\\\', '\;', '\,', '', '\n'], $t);
        $isi = ['BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//Vibetool//HRIS//ID', 'X-WR-CALNAME:'.$b(Pengaturan::ambil('nama_aplikasi'))];
        $acara = function (string $uid, Carbon $m, Carbon $s, string $judul) use (&$isi, $b) {
            array_push($isi, 'BEGIN:VEVENT', "UID:{$uid}@".parse_url(config('app.url'), PHP_URL_HOST), 'DTSTAMP:'.now()->utc()->format('Ymd\THis\Z'), 'DTSTART;VALUE=DATE:'.$m->format('Ymd'), 'DTEND;VALUE=DATE:'.$s->copy()->addDay()->format('Ymd'), 'SUMMARY:'.$b($judul), 'END:VEVENT');
        };
        foreach (HariLibur::where('tanggal', '>=', $dari)->where(fn ($q) => $q->whereNull('perusahaan_id')->orWhere('perusahaan_id', $k->perusahaan_id))->get() as $l) {
            $acara("libur-{$l->id}", $l->tanggal, $l->tanggal, $l->nama);
        }
        $tim = Karyawan::where('departemen_id', $k->departemen_id)->where('perusahaan_id', $k->perusahaan_id)->where('status', 'aktif')->pluck('id');
        foreach (Cuti::with('karyawan', 'jenisCuti')->whereIn('karyawan_id', $tim->push($k->id))->where('status', 'disetujui')->where('selesai', '>=', $dari)->get() as $c) {
            $acara("cuti-{$c->id}", $c->mulai, $c->selesai, $c->karyawan_id === $k->id ? $c->jenisCuti->nama : $c->karyawan->nama.' tidak masuk');
        }
        $isi[] = 'END:VCALENDAR';

        return response(implode("\r\n", $isi)."\r\n", 200, ['Content-Type' => 'text/calendar; charset=utf-8']);
    }

    public function lihatPengajuan(string $jenis, int $id)
    {
        abort_unless(isset(AlurPengajuan::JENIS[$jenis]), 404);
        $x = (AlurPengajuan::JENIS[$jenis][0])::where('karyawan_id', $this->k()->id)->findOrFail($id);

        return view('saya.pengajuan-lihat', ['x' => $x, 'jenis' => $jenis, 'nama' => AlurPengajuan::JENIS[$jenis][1], 'm' => Modul::ada($jenis) ? Modul::ambil($jenis) : null, 'langkah' => Persetujuan::with('penyetuju', 'peran', 'diputusOleh')->where('jenis', $jenis)->where('objek_id', $id)->orderBy('langkah')->get()]);
    }

    public function batalkan(string $jenis, int $id)
    {
        abort_unless(isset(AlurPengajuan::JENIS[$jenis]), 404);
        AlurPengajuan::batalkan($jenis, (AlurPengajuan::JENIS[$jenis][0])::where('karyawan_id', $this->k()->id)->findOrFail($id));

        return back()->with('ok', 'Pengajuan dibatalkan.');
    }

    /** Laporan perjalanan dinas setelah pulang. */
    public function laporDinas(Request $r, int $id)
    {
        $x = PerjalananDinas::where('karyawan_id', $this->k()->id)->where('status', 'disetujui')->findOrFail($id);
        $x->update($r->validate(['realisasi' => 'required|integer|min:0', 'laporan' => 'required|string|max:10000'], [], ['realisasi' => 'biaya sebenarnya']) + ['status' => 'selesai']);

        return back()->with('ok', 'Laporan perjalanan disimpan.');
    }

    // ---- Formulir buatan HR ----

    public function formulir(int $id)
    {
        $f = Formulir::where('aktif', true)->findOrFail($id);

        return view('saya.formulir', ['f' => $f, 'kolom' => self::kolomFormulir($f)]);
    }

    /** @return array<string,Kolom> */
    public static function kolomFormulir(Formulir $f): array
    {
        $h = [];
        foreach ($f->kolom ?? [] as $i => $c) {
            $tipe = $c['jenis'] === 'pilih' ? 'pilih:'.implode(',', array_map(fn ($p) => str_replace([',', '=', '|'], ' ', $p), (array) ($c['pilihan'] ?? []))) : $c['jenis'];
            $h["i{$i}"] = new Kolom("i{$i}", str_replace('|', ' ', $c['label'])."|{$tipe}".(! empty($c['wajib']) ? '|wajib' : ''));
        }

        return $h;
    }

    public function isiFormulir(Request $r, int $id)
    {
        $f = Formulir::where('aktif', true)->findOrFail($id);
        $kolom = self::kolomFormulir($f);
        $d = $r->validate(array_map(fn ($c) => $c->aturan(null, 'isian_formulir'), $kolom), [], array_map(fn ($c) => $c->label, $kolom));
        $jawab = array_values(array_map(fn ($n, $c) => ['label' => $c->label, 'isi' => $d[$n] ?? null], array_keys($kolom), $kolom));
        $x = IsianFormulir::create(['formulir_id' => $f->id, 'karyawan_id' => $this->k()->id, 'jawaban' => $jawab, 'status' => $f->perlu_persetujuan ? 'diajukan' : 'disetujui']);
        if ($f->perlu_persetujuan) {
            AlurPengajuan::mulai('isian_formulir', $x);
        }

        return redirect("/saya/pengajuan/isian_formulir/{$x->id}")->with('ok', 'Formulir dikirim.');
    }

    // ---- Slip ----

    public static function slipTerbit(Karyawan $k)
    {
        return SlipGaji::with('periodeGaji')->where('karyawan_id', $k->id)->where('ditahan', false)->whereHas('periodeGaji', fn ($q) => $q->where('terbit', true)->where('simulasi', false));
    }

    public function slip()
    {
        $k = $this->k();

        return view('saya.slip', ['slip' => self::slipTerbit($k)->get()->sortByDesc(fn ($s) => $s->periodeGaji->tanggal_bayar)->values(), 'bukti' => BuktiPotong::where('karyawan_id', $k->id)->where('terbit', true)->latest('tahun')->get()]);
    }

    public function lihatSlip(int $id)
    {
        $s = self::slipTerbit($this->k())->with('slipRincian', 'karyawan.perusahaan', 'karyawan.jabatan', 'karyawan.departemen')->findOrFail($id);
        if (! $s->diterima_pada) {
            $s->forceFill(['diterima_pada' => now()])->saveQuietly();
        }

        return view('saya.slip-lihat', ['s' => $s]);
    }

    public function pdfSlip(int $id)
    {
        return GajiController::pdfSlip(self::slipTerbit($this->k())->findOrFail($id));
    }

    // ---- Profil ----

    public function profil()
    {
        $k = $this->k()->load('perusahaan', 'departemen', 'jabatan', 'atasan', 'lokasi', 'keluarga', 'pendidikan', 'kontrak', 'sertifikat');

        return view('saya.profil', ['k' => $k, 'm' => Modul::ambil('karyawan'), 'tunggu' => PerubahanData::where('karyawan_id', $k->id)->where('status', 'diajukan')->first(), 'dokumen' => $k->dokumenKaryawan()->where('rahasia', false)->get(), 'aset' => Aset::where('pemegang_id', $k->id)->get(), 'wajah' => Pengaturan::ambil('absen_wajah') !== 'mati']);
    }

    public function ubahProfil()
    {
        $m = Modul::ambil('karyawan');

        return view('saya.profil-ubah', ['k' => $this->k(), 'kolom' => array_map(fn ($n) => $m->kolom[$n], SetelahDisetujui::DATA_DIRI)]);
    }

    public function simpanProfil(Request $r)
    {
        $k = $this->k();
        $m = Modul::ambil('karyawan');
        $aturan = [];
        foreach (SetelahDisetujui::DATA_DIRI as $n) {
            $aturan[$n] = $m->kolom[$n]->aturan($k, 'karyawan');
            $aturan[$n][0] = 'nullable';
        }
        $d = $r->validate($aturan + ['alasan' => 'nullable|string|max:500', 'foto' => 'nullable|image|max:5120|mimes:jpg,jpeg,png,webp'], [], $m->label());
        if ($f = $r->file('foto')) {
            $lama = $k->foto;
            $k->update(['foto' => $f->store('unggahan/karyawan', 'local')]);
            $lama && Storage::disk('local')->delete($lama);
        }
        $ubah = [];
        foreach (SetelahDisetujui::DATA_DIRI as $n) {
            $lama = $k->$n instanceof \DateTimeInterface ? $k->$n->format('Y-m-d') : (string) $k->$n;
            if (filled($d[$n] ?? null) && (string) $d[$n] !== $lama) {
                $ubah[$n] = $d[$n];
            }
        }
        if (! $ubah) {
            return redirect('/saya/profil')->with($f ? 'ok' : 'gagal', $f ? 'Foto profil diganti.' : 'Tidak ada data yang berubah.');
        }
        if (PerubahanData::where('karyawan_id', $k->id)->where('status', 'diajukan')->exists()) {
            throw ValidationException::withMessages(['alasan' => 'Perubahan sebelumnya masih menunggu persetujuan HR.']);
        }
        $x = PerubahanData::create(['karyawan_id' => $k->id, 'perubahan' => $ubah, 'alasan' => $d['alasan'] ?? null, 'status' => 'diajukan']);
        AlurPengajuan::mulai('perubahan_data', $x);

        return redirect('/saya/profil')->with('ok', 'Perubahan dikirim ke HR. Data Anda berganti setelah disetujui.');
    }

    public function orientasi()
    {
        return view('saya.orientasi', ['daftar' => $this->k()->daftarTugas()->with('daftarTugasButir')->latest('id')->get()]);
    }

    public function lainnya()
    {
        return view('saya.lainnya', ['k' => $this->k()]);
    }

    public function kalender(Request $r)
    {
        $k = $this->k();
        $bulan = rescue(fn () => Carbon::parse($r->query('bulan', today()->format('Y-m')).'-01'), today()->startOfMonth(), false);
        $akhir = $bulan->copy()->endOfMonth();
        $tim = Karyawan::where('departemen_id', $k->departemen_id)->where('perusahaan_id', $k->perusahaan_id)->where('status', 'aktif')->pluck('id');

        // Rekan hanya melihat siapa yang tidak masuk, bukan alasan atau jenis cutinya.
        return view('saya.kalender', ['bulan' => $bulan, 'cuti' => Cuti::with('karyawan')->whereIn('karyawan_id', $tim)->where('status', 'disetujui')->where('mulai', '<=', $akhir->toDateString())->where('selesai', '>=', $bulan->toDateString())->orderBy('mulai')->get(),
            'libur' => HariLibur::whereBetween('tanggal', [$bulan->toDateString(), $akhir->toDateString()])->where(fn ($q) => $q->whereNull('perusahaan_id')->orWhere('perusahaan_id', $k->perusahaan_id))->orderBy('tanggal')->get()]);
    }
}
