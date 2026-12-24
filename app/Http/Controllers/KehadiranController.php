<?php

namespace App\Http\Controllers;

use App\Dukungan\Lingkup;
use App\Dukungan\Qr;
use App\Layanan\AlurPengajuan;
use App\Layanan\Kehadiran;
use App\Layanan\PengelolaCuti;
use App\Layanan\TabelBerkas;
use App\Models\Absensi;
use App\Models\Cuti;
use App\Models\Departemen;
use App\Models\HariLibur;
use App\Models\Jadwal;
use App\Models\JejakLokasi;
use App\Models\JenisCuti;
use App\Models\Karyawan;
use App\Models\Kunjungan;
use App\Models\Lokasi;
use App\Models\MesinAbsen;
use App\Models\Pengaturan;
use App\Models\Persetujuan;
use App\Models\Shift;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\ValidationException;

class KehadiranController extends Controller
{
    private function karyawan(Request $r)
    {
        return Lingkup::karyawan(Karyawan::with('polaKerja', 'perusahaan', 'lokasi', 'departemen', 'jabatan')->where('karyawan.status', 'aktif'), $this->u())
            ->when($r->query('departemen_id'), fn ($q, $d) => $q->where('departemen_id', $d))->when($r->query('perusahaan_id'), fn ($q, $d) => $q->where('perusahaan_id', $d))
            ->when($r->query('cari'), fn ($q, $c) => $q->where('nama', 'like', '%'.addcslashes($c, '%_\\').'%'))->orderBy('nama');
    }

    private function tanggal(Request $r, string $k = 'tanggal'): Carbon
    {
        return rescue(fn () => Carbon::parse($r->query($k) ?: today())->startOfDay(), today(), false);
    }

    public function harian(Request $r)
    {
        $this->harus('kehadiran');
        $tgl = $this->tanggal($r);
        $baris = [];
        $jumlah = ['hadir' => 0, 'telat' => 0, 'cuti' => 0, 'alpa' => 0, 'belum' => 0, 'libur' => 0];
        $absen = Absensi::with('lokasi')->where('tanggal', $tgl->toDateString())->get()->keyBy('karyawan_id');
        foreach ($this->karyawan($r)->get() as $k) {
            $h = Kehadiran::rekap($k, $tgl, $tgl)['harian'][$tgl->toDateString()];
            if ($h['status'] === 'di_luar_masa_kerja') {
                continue;
            }
            $jumlah[$h['status']] = ($jumlah[$h['status']] ?? 0) + 1;
            if (! $r->query('status') || $r->query('status') === $h['status'] || ($r->query('status') === 'tanda' && ! empty($h['tanda']))) {
                $baris[] = [$k, $h, $absen[$k->id] ?? null];
            }
        }

        return view('kehadiran.harian', ['tgl' => $tgl, 'baris' => $baris, 'jumlah' => $jumlah, 'departemen' => Lingkup::terapkan(Departemen::query(), $this->u())->orderBy('nama')->get()]);
    }

    public function rekap(Request $r)
    {
        $this->harus('kehadiran');
        $dari = $r->query('dari') ? $this->tanggal($r, 'dari') : today()->startOfMonth();
        $sampai = $r->query('sampai') ? $this->tanggal($r, 'sampai') : today();
        if ($dari->diffInDays($sampai) > 92 || $sampai->lt($dari)) {
            throw ValidationException::withMessages(['dari' => 'Rentang rekap paling panjang 3 bulan.']);
        }
        $baris = $this->karyawan($r)->get()->map(fn ($k) => [$k, Kehadiran::rekap($k, $dari, $sampai)]);
        if ($r->query('unduh')) {
            $isi = [['NIK', 'Nama', 'Departemen', 'Hari kerja', 'Hadir', 'Telat (kali)', 'Telat (menit)', 'Cuti', 'Tidak masuk', 'Jam kerja']];
            foreach ($baris as [$k, $x]) {
                $isi[] = [$k->nik_karyawan, $k->nama, $k->departemen?->nama, $x['hari_aktif'], $x['hadir'], $x['telat_kali'], $x['telat_menit'], $x['cuti'], $x['alpa'], round($x['kerja_menit'] / 60, 1)];
            }

            return TabelBerkas::unduh('Rekap kehadiran', ['Rekap' => $isi]);
        }

        return view('kehadiran.rekap', ['baris' => $baris, 'dari' => $dari, 'sampai' => $sampai, 'departemen' => Lingkup::terapkan(Departemen::query(), $this->u())->orderBy('nama')->get()]);
    }

    public function jadwal(Request $r)
    {
        $this->harus('kehadiran');
        $mulai = $this->tanggal($r, 'mulai')->startOfWeek();
        $hari = collect(range(0, 6))->map(fn ($i) => $mulai->copy()->addDays($i));
        $k = $this->karyawan($r)->paginate(40)->withQueryString();
        $jadwal = Jadwal::whereIn('karyawan_id', $k->pluck('id'))->whereBetween('tanggal', [$hari[0]->toDateString(), $hari[6]->toDateString()])->get()->keyBy(fn ($j) => $j->karyawan_id.'|'.$j->tanggal->toDateString());
        $cuti = Cuti::whereIn('karyawan_id', $k->pluck('id'))->where('status', 'disetujui')->where('mulai', '<=', $hari[6]->toDateString())->where('selesai', '>=', $hari[0]->toDateString())->get()->groupBy('karyawan_id');
        $jam = [];
        $biaya = 0;
        foreach ($k as $x) {
            foreach ($hari as $h) {
                $j = Kehadiran::jadwal($x, $h, $jadwal[$x->id.'|'.$h->toDateString()] ?? null, true);
                if ($j['shift'] && ! $j['libur']) {
                    $m = Carbon::parse($j['shift']->masuk)->diffInMinutes(Carbon::parse($j['shift']->pulang), false);
                    $jam[$x->id] = ($jam[$x->id] ?? 0) + (($m <= 0 ? $m + 1440 : $m) - $j['shift']->istirahat_menit) / 60;
                }
            }
            $biaya += ($jam[$x->id] ?? 0) * ($x->gaji_pokok ? $x->gaji_pokok / 173 : $x->upah_harian / 8);
        }

        return view('kehadiran.jadwal', ['karyawan' => $k, 'hari' => $hari, 'jadwal' => $jadwal, 'cuti' => $cuti, 'jam' => $jam, 'biaya' => $this->u()->bisa('gaji') ? $biaya : null, 'shift' => Shift::where('aktif', true)->orderBy('masuk')->get(), 'kelola' => $this->u()->bisa('kehadiran', 'kelola'),
            'departemen' => Lingkup::terapkan(Departemen::query(), $this->u())->orderBy('nama')->get()]);
    }

    public function simpanJadwal(Request $r)
    {
        $this->harus('kehadiran', 'kelola');
        $d = $r->validate(['jadwal' => 'required|array|max:60', 'jadwal.*' => 'array|max:7', 'jadwal.*.*' => 'nullable|string|max:10']);
        $shift = Shift::pluck('id')->flip();
        $n = 0;
        DB::transaction(function () use ($d, $shift, &$n) {
            foreach ($d['jadwal'] as $kid => $hari) {
                $this->dalamLingkup((int) $kid);
                foreach ($hari as $tgl => $v) {
                    $tgl = Carbon::parse($tgl)->toDateString();
                    if ($v === null || $v === '') { // kembali ke pola kerja
                        $n += Jadwal::where('karyawan_id', $kid)->where('tanggal', $tgl)->delete();

                        continue;
                    }
                    abort_unless($v === 'libur' || isset($shift[(int) $v]), 422);
                    Jadwal::updateOrCreate(['karyawan_id' => $kid, 'tanggal' => $tgl], ['shift_id' => $v === 'libur' ? null : (int) $v, 'libur' => $v === 'libur']);
                    $n++;
                }
            }
        });

        return back()->with('ok', 'Jadwal disimpan.');
    }

    /** Rotasi otomatis: urutan shift dan libur diputar untuk tiap karyawan, dengan jeda antar shift minimal 11 jam. */
    public function susunJadwal(Request $r)
    {
        $this->harus('kehadiran', 'kelola');
        $d = $r->validate(['mulai' => 'required|date', 'minggu' => 'required|integer|min:1|max:8', 'departemen_id' => 'required|exists:departemen,id', 'pola' => 'required|string|max:200'], [], ['pola' => 'urutan']);
        $kode = Shift::where('aktif', true)->get()->keyBy(fn ($s) => strtoupper($s->kode));
        $pola = array_values(array_filter(array_map('trim', preg_split('/[\s,]+/', strtoupper($d['pola'])))));
        foreach ($pola as $p) {
            if ($p !== 'L' && ! isset($kode[$p])) {
                throw ValidationException::withMessages(['pola' => "Kode \"{$p}\" bukan kode shift. Gunakan ".$kode->keys()->implode(', ').' atau L untuk libur.']);
            }
        }
        if (! in_array('L', $pola, true)) {
            throw ValidationException::withMessages(['pola' => 'Urutan harus memuat L supaya ada libur mingguan.']);
        }
        foreach ($pola as $i => $p) {
            $q = $pola[($i + 1) % count($pola)];
            if ($p !== 'L' && $q !== 'L') {
                $selesai = Carbon::parse($kode[$p]->pulang);
                if ($kode[$p]->lintas_hari) {
                    $selesai->addDay();
                }
                if ($selesai->diffInHours(Carbon::parse($kode[$q]->masuk)->addDay(), false) < 11) {
                    throw ValidationException::withMessages(['pola' => "Jeda dari {$p} ke {$q} kurang dari 11 jam. Selipkan L di antaranya."]);
                }
            }
        }
        $mulai = Carbon::parse($d['mulai'])->startOfWeek();
        $n = 0;
        DB::transaction(function () use ($d, $pola, $kode, $mulai, &$n) {
            foreach (Lingkup::karyawan(Karyawan::where('karyawan.status', 'aktif')->where('departemen_id', $d['departemen_id']), $this->u())->orderBy('id')->get()->values() as $i => $k) {
                for ($h = 0; $h < $d['minggu'] * 7; $h++) {
                    $p = $pola[($h + $i) % count($pola)];
                    Jadwal::updateOrCreate(['karyawan_id' => $k->id, 'tanggal' => $mulai->copy()->addDays($h)->toDateString()], ['shift_id' => $p === 'L' ? null : $kode[$p]->id, 'libur' => $p === 'L']);
                }
                $n++;
            }
        });

        return redirect('/jadwal?mulai='.$mulai->toDateString().'&departemen_id='.$d['departemen_id'])->with('ok', "Jadwal {$n} karyawan disusun untuk {$d['minggu']} minggu.");
    }

    public function peta(Request $r)
    {
        $this->harus('kehadiran');
        $tgl = $this->tanggal($r);
        $id = $this->karyawan($r)->pluck('id');
        $rentang = [$tgl->copy()->startOfDay(), $tgl->copy()->endOfDay()];

        return view('kehadiran.peta', ['tgl' => $tgl, 'data' => [
            'lokasi' => Lingkup::terapkan(Lokasi::whereNotNull('lintang'), $this->u())->get()->map(fn ($l) => ['nama' => $l->nama, 'lat' => $l->lintang, 'lng' => $l->bujur, 'radius' => $l->radius]),
            'absen' => Absensi::with('karyawan')->whereIn('karyawan_id', $id)->where('tanggal', $tgl->toDateString())->whereNotNull('masuk_lintang')->get()->map(fn ($a) => ['nama' => $a->karyawan->nama, 'lat' => $a->masuk_lintang, 'lng' => $a->masuk_bujur, 'jam' => jam($a->masuk), 'tanda' => (bool) $a->tanda]),
            'kunjungan' => Kunjungan::with('karyawan')->whereIn('karyawan_id', $id)->whereBetween('masuk', $rentang)->get()->map(fn ($a) => ['nama' => $a->karyawan->nama, 'klien' => $a->klien, 'lat' => $a->lintang, 'lng' => $a->bujur, 'jam' => jam($a->masuk)]),
            'jejak' => JejakLokasi::with('karyawan')->whereIn('karyawan_id', $id)->whereBetween('waktu', $rentang)->orderBy('waktu')->get()->groupBy('karyawan_id')->map(fn ($g) => ['nama' => $g[0]->karyawan->nama, 'terakhir' => jam($g->last()->waktu), 'titik' => $g->map(fn ($j) => [$j->lintang, $j->bujur])->values()])->values(),
        ], 'lacak' => Pengaturan::nyala('lacak_lokasi')]);
    }

    public function kalender(Request $r)
    {
        $this->harus('cuti');
        $bulan = rescue(fn () => Carbon::parse($r->query('bulan', today()->format('Y-m')).'-01'), today()->startOfMonth(), false);
        $id = $this->karyawan($r)->pluck('id');

        return view('kehadiran.kalender', ['bulan' => $bulan, 'cuti' => Cuti::with('karyawan', 'jenisCuti')->whereIn('karyawan_id', $id)->whereIn('status', ['disetujui', 'diajukan'])->where('mulai', '<=', $bulan->copy()->endOfMonth()->toDateString())->where('selesai', '>=', $bulan->toDateString())->orderBy('mulai')->get(),
            'libur' => HariLibur::whereBetween('tanggal', [$bulan->toDateString(), $bulan->copy()->endOfMonth()->toDateString()])->get()->keyBy(fn ($h) => $h->tanggal->toDateString())]);
    }

    public function saldo(Request $r)
    {
        $this->harus('cuti');
        $jenis = JenisCuti::where('potong_saldo', true)->where('aktif', true)->orderBy('id')->get();
        $k = $this->karyawan($r)->paginate(40)->withQueryString();

        return view('kehadiran.saldo', ['jenis' => $jenis, 'karyawan' => $k, 'saldo' => $k->mapWithKeys(fn ($x) => [$x->id => $jenis->mapWithKeys(fn ($j) => [$j->id => PengelolaCuti::saldo($x, $j)])]), 'kelola' => $this->u()->bisa('cuti', 'kelola') && $this->u()->lingkup() === 'semua']);
    }

    public function jalankanSaldo(Request $r)
    {
        $this->harus('cuti', 'kelola');
        $this->harusSemua();
        $n = $r->input('aksi') === 'tutup' ? PengelolaCuti::tutupTahun((int) now()->year - 1) : PengelolaCuti::berikanJatah((int) now()->year);

        return back()->with('ok', $n ? "{$n} catatan saldo dibuat." : 'Semua saldo sudah sesuai, tidak ada yang berubah.');
    }

    // ---- Persetujuan ----

    public function persetujuan()
    {
        $tunggu = AlurPengajuan::untuk($this->u())->map(fn ($p) => [$p, $o = AlurPengajuan::objek($p), AlurPengajuan::ringkas($p->jenis, $o)]);

        return view('persetujuan.daftar', ['tunggu' => $tunggu, 'riwayat' => Persetujuan::where('diputus_oleh', $this->u()->id)->latest('diputus_pada')->limit(20)->get()->map(fn ($p) => [$p, $o = AlurPengajuan::objek($p), $o ? AlurPengajuan::ringkas($p->jenis, $o) : ''])->filter(fn ($x) => $x[1])]);
    }

    public function putuskan(Request $r, int $id)
    {
        $d = $r->validate(['keputusan' => 'required|in:setuju,tolak', 'catatan' => 'nullable|string|max:500']);
        $p = Persetujuan::findOrFail($id);
        AlurPengajuan::putuskan($p, $this->u(), $d['keputusan'] === 'setuju', $d['catatan'] ?? null);

        return back()->with('ok', $d['keputusan'] === 'setuju' ? 'Pengajuan disetujui.' : 'Pengajuan ditolak dan alasannya dikirim ke karyawan.');
    }

    public function putuskanBanyak(Request $r)
    {
        $id = $r->validate(['pilih' => 'required|array|max:100', 'pilih.*' => 'integer'], ['pilih.required' => 'Pilih paling sedikit satu pengajuan.'])['pilih'];
        foreach (Persetujuan::whereIn('id', $id)->get() as $p) {
            AlurPengajuan::putuskan($p, $this->u(), true);
        }

        return back()->with('ok', count($id).' pengajuan disetujui.');
    }

    // ---- Kios QR ----

    public function kios(Request $r, Lokasi $lokasi)
    {
        abort_unless(Pengaturan::nyala('kiosk_aktif'), 404);

        return view('kehadiran.kios', ['l' => $lokasi, 'qr' => Qr::svg(url(self::jalurQr($lokasi)), 380)]);
    }

    public function kiosQr(Lokasi $lokasi)
    {
        abort_unless(Pengaturan::nyala('kiosk_aktif'), 404);

        return response(Qr::svg(url(self::jalurQr($lokasi)), 380), 200, ['Content-Type' => 'image/svg+xml', 'Cache-Control' => 'no-store']);
    }

    public static function jalurQr(Lokasi $l, ?int $langkah = null): string
    {
        $langkah ??= intdiv(time(), 30);

        return "/saya/absen-qr/{$l->id}/{$langkah}/".substr(hash_hmac('sha256', "{$l->id}|{$langkah}", config('app.key')), 0, 24);
    }

    /** Karyawan memindai QR di layar kios. Kode berganti tiap 30 detik. */
    public function absenQr(Lokasi $lokasi, int $langkah, string $tanda)
    {
        $k = $this->u()->karyawan ?? abort(403, 'Akun ini tidak terhubung ke data karyawan.');
        $sah = Pengaturan::nyala('kiosk_aktif') && $lokasi->aktif && $lokasi->perusahaan_id === $k->perusahaan_id && abs(intdiv(time(), 30) - $langkah) <= 2 && hash_equals(substr(hash_hmac('sha256', "{$lokasi->id}|{$langkah}", config('app.key')), 0, 24), $tanda);
        if (! $sah) {
            return redirect('/saya')->with('gagal', 'Kode QR sudah berganti. Pindai lagi dari layar kios.');
        }
        try {
            $a = Kehadiran::catat($k, 'otomatis', now(), ['sumber' => 'qr', 'lintang' => $lokasi->lintang, 'bujur' => $lokasi->bujur]);
        } catch (ValidationException $e) {
            return redirect('/saya')->with('gagal', collect($e->errors())->flatten()->first());
        }

        return redirect('/saya')->with('ok', $a->pulang ? 'Absen pulang tercatat pukul '.jam($a->pulang).'.' : 'Absen masuk tercatat pukul '.jam($a->masuk).'.');
    }

    /** Pemindai kartu atau ketikan kode kartu di kios. */
    public function kiosKartu(Request $r, Lokasi $lokasi)
    {
        abort_unless(Pengaturan::nyala('kiosk_aktif'), 404);
        $kode = strtoupper(trim((string) $r->validate(['kode' => 'required|string|max:40'])['kode']));
        $k = Karyawan::where('kode_kartu', $kode)->where('perusahaan_id', $lokasi->perusahaan_id)->where('status', 'aktif')->first();
        if (! $k) {
            return back()->with('gagal', 'Kartu tidak dikenal.');
        }
        $a = Kehadiran::catat($k, 'otomatis', now(), ['sumber' => 'kartu', 'lintang' => $lokasi->lintang, 'bujur' => $lokasi->bujur]);

        return back()->with('ok', "{$k->nama}: ".($a->pulang ? 'pulang '.jam($a->pulang) : 'masuk '.jam($a->masuk)));
    }

    public static function tautanKios(Lokasi $l): string
    {
        return URL::signedRoute('kios', ['lokasi' => $l->id]);
    }

    // ---- Mesin absen (protokol ADMS) ----

    private function mesin(Request $r): MesinAbsen
    {
        $m = MesinAbsen::where('nomor_seri', (string) $r->query('SN'))->where('aktif', true)->first();
        abort_unless($m, 403, 'Mesin belum terdaftar.');
        $m->forceFill(['terakhir_kontak' => now()])->saveQuietly();

        return $m;
    }

    public function adms(Request $r)
    {
        $m = $this->mesin($r);
        if ($r->isMethod('get')) {
            return response("GET OPTION FROM: {$m->nomor_seri}\nATTLOGStamp=None\nOPERLOGStamp=9999\nATTPHOTOStamp=None\nErrorDelay=30\nDelay=10\nTransTimes=00:00;14:05\nTransInterval=1\nTransFlag=TransData AttLog\nTimeZone=7\nRealtime=1\nEncrypt=None\n")->header('Content-Type', 'text/plain');
        }
        $n = strtoupper((string) $r->query('table')) === 'ATTLOG' ? $this->catatLog($m, (string) $r->getContent())['tercatat'] : 0;

        return response("OK: {$n}\n")->header('Content-Type', 'text/plain');
    }

    public function admsPerintah(Request $r)
    {
        $this->mesin($r);

        return response("OK\n")->header('Content-Type', 'text/plain');
    }

    /** Baris log: PIN, waktu, lalu kolom lain, dipisah tab atau koma. */
    private function catatLog(MesinAbsen $m, string $isi): array
    {
        $h = ['tercatat' => 0, 'tak_dikenal' => [], 'gagal' => 0];
        $baris = [];
        foreach (preg_split('/\R/', $isi) as $b) {
            $x = preg_split('/\t|,|;/', trim($b));
            if (count($x) >= 2 && preg_match('/^\d{4}-\d{2}-\d{2} \d{1,2}:\d{2}/', trim($x[1])) && strlen($x[0]) <= 30) {
                $baris[] = [trim($x[0]), trim($x[1]), $b];
            }
        }
        usort($baris, fn ($a, $b) => $a[1] <=> $b[1]);
        $zona = $m->lokasi?->zona ?? config('app.timezone');
        foreach ($baris as [$pin, $waktu, $mentah]) {
            $k = Karyawan::where('perusahaan_id', $m->perusahaan_id)->where('pin_mesin', $pin)->where('status', 'aktif')->first();
            if (! $k) {
                $h['tak_dikenal'][$pin] = true;

                continue;
            }
            try {
                Kehadiran::catat($k, 'otomatis', Carbon::parse($waktu, $zona), ['sumber' => 'mesin', 'mesin_absen_id' => $m->id, 'kunci_unik' => "m{$m->id}-{$pin}-{$waktu}", 'mentah' => ['baris' => mb_substr($mentah, 0, 200)]]);
                $h['tercatat']++;
            } catch (\Throwable) {
                $h['gagal']++;
            }
        }

        return $h;
    }

    public function imporLog(Request $r)
    {
        $this->harus('kehadiran', 'kelola');
        $d = $r->validate(['mesin_absen_id' => 'required|exists:mesin_absen,id', 'log' => 'required|file|max:20480'], [], ['log' => 'berkas log']);
        $m = Lingkup::terapkan(MesinAbsen::query(), $this->u())->findOrFail($d['mesin_absen_id']);
        $h = $this->catatLog($m, (string) file_get_contents($r->file('log')->getRealPath()));

        return back()->with('ok', "{$h['tercatat']} catatan masuk.".($h['tak_dikenal'] ? ' PIN tidak dikenal: '.implode(', ', array_slice(array_keys($h['tak_dikenal']), 0, 15)).'.' : '').($h['gagal'] ? " {$h['gagal']} baris dilewati." : ''));
    }
}
