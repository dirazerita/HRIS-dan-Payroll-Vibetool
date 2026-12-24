<?php

namespace App\Http\Controllers;

use App\Dukungan\Audit;
use App\Dukungan\Lingkup;
use App\Dukungan\Menu;
use App\Dukungan\Totp;
use App\Layanan\AlurPengajuan;
use App\Layanan\Kehadiran;
use App\Layanan\PengelolaCuti;
use App\Layanan\SiarPengumuman;
use App\Models\Absensi;
use App\Models\Cuti;
use App\Models\JenisCuti;
use App\Models\Karyawan;
use App\Models\Lamaran;
use App\Models\Pengaturan;
use App\Models\PeriodeGaji;
use App\Models\Persetujuan;
use App\Models\SlipGaji;
use App\Models\TokenApi;
use App\Models\User;
use App\Modul\Modul;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ApiController extends Controller
{
    private function k(): Karyawan
    {
        return $this->u()->karyawan ?? abort(403, 'Akun ini tidak terhubung ke data karyawan.');
    }

    // ---- Aplikasi HP ----

    public function masuk(Request $r)
    {
        $d = $r->validate(['email' => 'required|email', 'password' => 'required|string', 'kode' => 'nullable|string|max:20', 'perangkat' => 'nullable|string|max:120']);
        $kunci = 'masuk:'.Str::lower($d['email']).'|'.$r->ip();
        if (RateLimiter::tooManyAttempts($kunci, 5)) {
            throw ValidationException::withMessages(['email' => 'Terlalu banyak percobaan. Coba lagi beberapa menit lagi.']);
        }
        $u = User::with('karyawan')->where('email', Str::lower($d['email']))->first();
        $salah = function (string $k, string $p) use ($kunci) {
            RateLimiter::hit($kunci, 300);
            throw ValidationException::withMessages([$k => $p]);
        };
        if (! $u || ! Hash::check($d['password'], $u->password) || ! $u->aktif) {
            $salah('email', 'Email atau kata sandi salah.');
        }
        if ($u->wajib_ganti_sandi) {
            throw ValidationException::withMessages(['password' => 'Ganti kata sandi sementara Anda dulu lewat web.']);
        }
        if ($u->totp_aktif) {
            if (empty($d['kode'])) {
                return response()->json(['perlu_kode' => true, 'message' => 'Masukkan kode verifikasi dua langkah.'], 422);
            }
            $l = Totp::cocok($u->totp_rahasia, $d['kode']);
            if (! $l || ! Cache::add("totp:{$u->id}:{$l}", 1, 120)) {
                $salah('kode', 'Kode salah atau sudah dipakai.');
            }
        }
        if (! $u->karyawan_id) {
            throw ValidationException::withMessages(['email' => 'Akun ini belum terhubung ke data karyawan.']);
        }
        RateLimiter::clear($kunci);
        $t = 'hris_'.Str::random(48);
        TokenApi::create(['user_id' => $u->id, 'nama' => 'Aplikasi HP', 'sidik' => hash('sha256', $t), 'jenis' => 'hp', 'perangkat' => $d['perangkat'] ?? null, 'kemampuan' => [], 'kedaluwarsa' => now()->addDays(180)]);
        Audit::tulis('masuk', 'users', $u->id, null, ['lewat' => 'aplikasi HP', 'perangkat' => $d['perangkat'] ?? null]);

        return ['token' => $t, 'nama' => $u->nama, 'aplikasi' => Pengaturan::ambil('nama_aplikasi')];
    }

    public function keluar(Request $r)
    {
        $r->attributes->get('token_api')->delete();

        return ['ok' => true];
    }

    public function beranda()
    {
        $k = $this->k()->load('polaKerja', 'perusahaan', 'lokasi', 'jabatan');
        $j = Kehadiran::jadwal($k, today());
        $a = SayaController::absenBerjalan($k);

        return ['nama' => $k->nama, 'jabatan' => $k->jabatan?->nama, 'perusahaan' => $k->perusahaan->nama, 'aplikasi' => Pengaturan::ambil('nama_aplikasi'), 'tanggal' => tgl(today(), 'dddd, D MMMM YYYY'),
            'jadwal' => $j['libur'] || ! $j['shift'] ? ($j['nama_libur'] ?: 'Libur') : $j['shift']->nama.', '.substr($j['shift']->masuk, 0, 5).' sampai '.substr($j['shift']->pulang, 0, 5),
            'masuk' => $a?->masuk ? jam($a->masuk) : null, 'pulang' => $a?->pulang ? jam($a->pulang) : null, 'telat' => $a?->telat_menit ?? 0, 'atur' => SayaController::aturAbsen($k),
            'saldo' => JenisCuti::where('potong_saldo', true)->where('aktif', true)->get()->filter(fn ($x) => ! $x->jenis_kelamin || $x->jenis_kelamin === $k->jenis_kelamin)->map(fn ($x) => ['nama' => $x->nama, 'sisa' => PengelolaCuti::saldo($k, $x)['sisa']])->values(),
            'pengumuman' => SiarPengumuman::untuk($k)->limit(5)->get()->map(fn ($p) => ['id' => $p->id, 'judul' => $p->judul, 'isi' => $p->isi, 'waktu' => tgl_jam($p->terbit_pada)]), 'persetujuan' => AlurPengajuan::untuk($this->u())->count(), 'kabar' => $this->u()->notifikasi()->whereNull('dibaca_pada')->count()];
    }

    public function absen(Request $r)
    {
        $a = SayaController::terimaAbsen($this->k(), $r, 'android');
        $p = $r->input('jenis') === 'pulang';

        return ['pesan' => ($p ? 'Absen pulang tercatat pukul '.jam($a->pulang) : 'Absen masuk tercatat pukul '.jam($a->masuk)).'.', 'telat' => $a->telat_menit, 'catatan' => array_map(fn ($t) => Kehadiran::kalimatTanda($t, $a->masuk_jarak, $a->lokasi), $a->tanda ?? [])];
    }

    public function kehadiran(Request $r)
    {
        $b = rescue(fn () => Carbon::parse($r->query('bulan', today()->format('Y-m')).'-01'), today()->startOfMonth(), false);
        $x = Kehadiran::rekap($this->k(), $b, $b->copy()->endOfMonth());

        return ['bulan' => tgl($b, 'MMMM YYYY'), 'hadir' => $x['hadir'], 'telat' => $x['telat_kali'], 'cuti' => $x['cuti'], 'alpa' => $x['alpa'], 'harian' => collect($x['harian'])->filter(fn ($h, $t) => $t <= today()->toDateString() && $h['status'] !== 'di_luar_masa_kerja')->map(fn ($h, $t) => ['tanggal' => tgl($t, 'ddd, D MMM'), 'status' => $h['status'], 'masuk' => $h['masuk'] ? jam($h['masuk']) : null, 'pulang' => $h['pulang'] ? jam($h['pulang']) : null, 'ket' => $h['libur'] ?? $h['cuti'] ?? null])->reverse()->values()];
    }

    public function pengajuan()
    {
        $k = $this->k();
        $b = collect();
        foreach (AlurPengajuan::JENIS as $j => [$kelas, $n]) {
            foreach ($kelas::where('karyawan_id', $k->id)->latest('id')->limit(20)->get() as $o) {
                $b[] = ['jenis' => $j, 'id' => $o->id, 'nama' => $n, 'ringkas' => AlurPengajuan::ringkas($j, $o), 'status' => $o->status, 'dibuat' => tgl($o->created_at), '_' => $o->created_at->timestamp];
            }
        }

        return ['daftar' => $b->sortByDesc('_')->take(40)->map(fn ($x) => Arr::except($x, '_'))->values(), 'jenis' => collect(SayaController::AJUKAN)->map(fn ($j) => ['kunci' => $j, 'nama' => AlurPengajuan::JENIS[$j][1]])];
    }

    /** Uraian isian supaya aplikasi HP bisa menampilkan formulir tanpa diperbarui saat aturannya berubah. */
    public function formulir(string $jenis)
    {
        abort_unless(in_array($jenis, SayaController::AJUKAN, true), 404);
        $m = Modul::ambil($jenis);

        return ['judul' => AlurPengajuan::JENIS[$jenis][1], 'bantuan' => $m->bantuan, 'isian' => array_map(function ($n) use ($m) {
            $k = $m->kolom[$n];
            $p = $k->tipe === 'relasi' ? Menu::pilihanRelasi($k) : $k->pilihan;

            return ['nama' => $n, 'label' => $k->label, 'tipe' => $k->tipe, 'wajib' => $k->wajib(), 'bawaan' => isset($k->opsi['bawaan']) ? ($k->opsi['bawaan'] === 'hari_ini' ? today()->toDateString() : (string) $k->opsi['bawaan']) : null, 'pilihan' => array_map(fn ($a, $b) => ['nilai' => (string) $a, 'label' => $b], array_keys($p), $p)];
        }, $m->ess)];
    }

    public function ajukan(Request $r, string $jenis)
    {
        return ['id' => SayaController::simpanPengajuan($this->k(), $jenis, $r)->id, 'pesan' => 'Pengajuan dikirim.'];
    }

    public function batalkan(string $jenis, int $id)
    {
        abort_unless(isset(AlurPengajuan::JENIS[$jenis]), 404);
        AlurPengajuan::batalkan($jenis, (AlurPengajuan::JENIS[$jenis][0])::where('karyawan_id', $this->k()->id)->findOrFail($id));

        return ['pesan' => 'Pengajuan dibatalkan.'];
    }

    public function persetujuan()
    {
        return ['daftar' => AlurPengajuan::untuk($this->u())->map(fn ($p) => ['id' => $p->id, 'jenis' => AlurPengajuan::JENIS[$p->jenis][1], 'nama' => ($o = AlurPengajuan::objek($p))->karyawan?->nama, 'ringkas' => AlurPengajuan::ringkas($p->jenis, $o), 'alasan' => $o->alasan ?? $o->keperluan ?? $o->uraian ?? null])];
    }

    public function putuskan(Request $r, int $id)
    {
        $d = $r->validate(['setuju' => 'required|boolean', 'catatan' => 'nullable|string|max:500']);
        AlurPengajuan::putuskan(Persetujuan::findOrFail($id), $this->u(), (bool) $d['setuju'], $d['catatan'] ?? null);

        return ['pesan' => $d['setuju'] ? 'Pengajuan disetujui.' : 'Pengajuan ditolak.'];
    }

    public function slip()
    {
        return ['daftar' => SayaController::slipTerbit($this->k())->get()->sortByDesc(fn ($s) => $s->periodeGaji->tanggal_bayar)->map(fn ($s) => ['id' => $s->id, 'nama' => $s->periodeGaji->nama, 'tanggal' => tgl($s->periodeGaji->tanggal_bayar), 'bersih' => $s->bersih])->values()];
    }

    public function lihatSlip(int $id)
    {
        $s = SayaController::slipTerbit($this->k())->with('slipRincian')->findOrFail($id);

        return ['nama' => $s->periodeGaji->nama, 'bersih' => $s->bersih, 'pendapatan' => $s->pendapatan, 'potongan' => $s->potongan, 'rincian' => $s->slipRincian->whereIn('jenis', ['pendapatan', 'potongan'])->sortBy('urutan')->map(fn ($r) => ['nama' => $r->nama, 'jenis' => $r->jenis, 'nominal' => $r->nominal])->values()];
    }

    public function pdfSlip(int $id)
    {
        return GajiController::pdfSlip(SayaController::slipTerbit($this->k())->findOrFail($id));
    }

    public function notifikasi()
    {
        $n = $this->u()->notifikasi()->limit(50)->get()->map(fn ($x) => ['id' => $x->id, 'judul' => $x->judul, 'isi' => $x->isi, 'waktu' => tgl_jam($x->created_at), 'baru' => ! $x->dibaca_pada]);
        // Aplikasi HP mengintip kabar baru di latar belakang tanpa menandainya sudah dibaca.
        request()->boolean('intip') || $this->u()->notifikasi()->whereNull('dibaca_pada')->update(['dibaca_pada' => now()]);

        return ['daftar' => $n];
    }

    // ---- Integrasi ----

    private function izin(string $i): void
    {
        abort_unless($this->u()->bisa($i), 403, 'Pemilik kunci ini tidak lagi punya izin tersebut.');
    }

    private function halaman($q, callable $f): array
    {
        $p = $q->paginate(min(200, max(1, (int) request('per_halaman', 50))));

        return ['data' => collect($p->items())->map($f)->values(), 'halaman' => $p->currentPage(), 'halaman_akhir' => $p->lastPage(), 'jumlah' => $p->total()];
    }

    public function xKaryawan(Request $r)
    {
        $this->izin('karyawan');

        return $this->halaman(Lingkup::karyawan(Karyawan::with('departemen', 'jabatan', 'perusahaan', 'lokasi', 'atasan'), $this->u())->when($r->query('status'), fn ($q, $s) => $q->where('karyawan.status', $s))->when($r->query('diubah_sejak'), fn ($q, $s) => $q->where('karyawan.updated_at', '>=', Carbon::parse($s)))->orderBy('id'),
            fn ($k) => ['id' => $k->id, 'nik' => $k->nik_karyawan, 'nama' => $k->nama, 'email' => $k->email, 'telepon' => $k->telepon, 'perusahaan' => $k->perusahaan?->nama, 'departemen' => $k->departemen?->nama, 'jabatan' => $k->jabatan?->nama, 'lokasi' => $k->lokasi?->nama, 'atasan_nik' => $k->atasan?->nik_karyawan, 'status_kerja' => $k->status_kerja, 'tanggal_masuk' => $k->tanggal_masuk->toDateString(), 'tanggal_keluar' => $k->tanggal_keluar?->toDateString(), 'status' => $k->status]);
    }

    public function xKehadiran(Request $r)
    {
        $this->izin('kehadiran');
        $d = $r->validate(['dari' => 'required|date', 'sampai' => 'required|date|after_or_equal:dari']);

        return $this->halaman(Lingkup::terapkan(Absensi::with('karyawan'), $this->u())->whereBetween('tanggal', [Carbon::parse($d['dari'])->toDateString(), Carbon::parse($d['sampai'])->toDateString()])->orderBy('id'),
            fn ($a) => ['nik' => $a->karyawan->nik_karyawan, 'tanggal' => $a->tanggal->toDateString(), 'masuk' => $a->masuk?->toIso8601String(), 'pulang' => $a->pulang?->toIso8601String(), 'status' => $a->status, 'telat_menit' => $a->telat_menit, 'kerja_menit' => $a->kerja_menit]);
    }

    public function xTulisKehadiran(Request $r)
    {
        abort_unless($this->u()->bisa('kehadiran', 'kelola'), 403);
        $d = $r->validate(['catatan' => 'required|array|max:500', 'catatan.*.nik' => 'required|string', 'catatan.*.waktu' => 'required|date|before_or_equal:+5 minutes', 'catatan.*.jenis' => 'nullable|in:masuk,pulang,otomatis', 'catatan.*.kunci' => 'nullable|string|max:80']);
        $h = [];
        foreach ($d['catatan'] as $c) {
            $k = Lingkup::karyawan(Karyawan::where('nik_karyawan', $c['nik']), $this->u())->first();
            try {
                $k ? Kehadiran::catat($k, $c['jenis'] ?? 'otomatis', Carbon::parse($c['waktu']), ['sumber' => 'api', 'kunci_unik' => isset($c['kunci']) ? "a{$k->id}-{$c['kunci']}" : null]) : throw ValidationException::withMessages(['nik' => 'NIK tidak ditemukan.']);
                $h[] = ['nik' => $c['nik'], 'ok' => true];
            } catch (ValidationException $e) {
                $h[] = ['nik' => $c['nik'], 'ok' => false, 'pesan' => collect($e->errors())->flatten()->first()];
            }
        }

        return ['hasil' => $h];
    }

    public function xCuti(Request $r)
    {
        $this->izin('cuti');

        return $this->halaman(Lingkup::terapkan(Cuti::with('karyawan', 'jenisCuti'), $this->u())->when($r->query('status'), fn ($q, $s) => $q->where('status', $s))->when($r->query('dari'), fn ($q, $s) => $q->where('selesai', '>=', Carbon::parse($s)->toDateString()))->orderBy('id'),
            fn ($c) => ['id' => $c->id, 'nik' => $c->karyawan->nik_karyawan, 'jenis' => $c->jenisCuti->nama, 'mulai' => $c->mulai->toDateString(), 'selesai' => $c->selesai->toDateString(), 'hari' => (float) $c->hari, 'status' => $c->status]);
    }

    public function xGaji(Request $r)
    {
        $this->izin('gaji');
        $this->harusSemua();
        $d = $r->validate(['tahun' => 'required|integer', 'bulan' => 'required|integer|between:1,12']);
        $id = Lingkup::terapkan(PeriodeGaji::where('tahun', $d['tahun'])->where('bulan', $d['bulan'])->where('simulasi', false)->whereIn('status', ['disetujui', 'dibayar']), $this->u())->pluck('id');

        return $this->halaman(SlipGaji::with('karyawan', 'periodeGaji', 'slipRincian')->whereIn('periode_gaji_id', $id)->orderBy('id'),
            fn ($s) => ['periode' => $s->periodeGaji->nama, 'nik' => $s->karyawan->nik_karyawan, 'pendapatan' => $s->pendapatan, 'potongan' => $s->potongan, 'pph21' => $s->pph, 'bersih' => $s->bersih, 'biaya_perusahaan' => $s->biaya_perusahaan, 'rincian' => $s->slipRincian->map(fn ($x) => ['kode' => $x->kode, 'nama' => $x->nama, 'jenis' => $x->jenis, 'nominal' => $x->nominal])]);
    }

    public function xLamaran(Request $r)
    {
        $this->izin('rekrutmen');
        $a = $this->u()->perusahaan_akses;

        return $this->halaman(Lamaran::with('pelamar', 'lowongan')->when($a, fn ($q) => $q->whereHas('lowongan', fn ($w) => $w->whereIn('perusahaan_id', $a)))->orderBy('id'), fn ($l) => ['id' => $l->id, 'lowongan' => $l->lowongan->judul, 'nama' => $l->pelamar->nama, 'email' => $l->pelamar->email, 'tahap' => $l->tahap, 'skor' => $l->skor, 'dibuat' => $l->created_at->toIso8601String()]);
    }
}
