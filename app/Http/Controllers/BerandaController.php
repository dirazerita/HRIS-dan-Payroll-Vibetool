<?php

namespace App\Http\Controllers;

use App\Dukungan\Lingkup;
use App\Dukungan\Menu;
use App\Layanan\AlurPengajuan;
use App\Layanan\Kehadiran;
use App\Layanan\TugasHarian;
use App\Models\Absensi;
use App\Models\Cuti;
use App\Models\HariLibur;
use App\Models\Karyawan;
use App\Models\Lamaran;
use App\Models\PeriodeGaji;
use App\Models\Tiket;
use App\Models\User;
use App\Penggajian\Regulasi;
use Illuminate\Http\Request;

class BerandaController extends Controller
{
    public function index()
    {
        $u = $this->u();
        $aktif = Lingkup::karyawan(Karyawan::with('perusahaan', 'polaKerja', 'lokasi', 'jabatan')->where('karyawan.status', 'aktif'), $u)->get();
        $id = $aktif->pluck('id');
        $kini = today()->toDateString();
        $d = ['u' => $u, 'jumlah' => $aktif->count(), 'tunggu' => AlurPengajuan::untuk($u)->take(6)->map(fn ($p) => [$p, $o = AlurPengajuan::objek($p), AlurPengajuan::ringkas($p->jenis, $o)])];
        if ($u->bisa('kehadiran')) {
            $absen = Absensi::whereIn('karyawan_id', $id)->where('tanggal', $kini)->whereNotNull('masuk')->get();
            $cuti = Cuti::with('karyawan', 'jenisCuti')->whereIn('karyawan_id', $id)->where('status', 'disetujui')->where('mulai', '<=', $kini)->where('selesai', '>=', $kini)->get();
            $kerja = $aktif->filter(fn ($k) => ($j = Kehadiran::jadwal($k, $kini))['shift'] && ! $j['libur']);
            $d += ['hadir' => $absen->count(), 'telat' => $absen->where('telat_menit', '>', 0)->count(), 'cuti' => $cuti, 'terjadwal' => $kerja->count(), 'belum' => $kerja->whereNotIn('id', $absen->pluck('karyawan_id'))->whereNotIn('id', $cuti->pluck('karyawan_id'))->count(),
                'minggu' => collect(range(13, 0))->map(fn ($i) => today()->subDays($i))->map(fn ($t) => [$t, Absensi::whereIn('karyawan_id', $id)->where('tanggal', $t->toDateString())->whereNotNull('masuk')->count()])];
        }
        if ($u->bisa('karyawan')) {
            $d['mendekat'] = $this->mendekat($u);
            $d['ultah'] = $aktif->filter(fn ($k) => $k->tanggal_lahir && ($n = $k->tanggal_lahir->copy()->year(today()->year)) && $n->betweenIncluded(today(), today()->addDays(14)))->sortBy(fn ($k) => $k->tanggal_lahir->format('md'));
        }
        if ($u->bisa('gaji') && $u->lingkup() === 'semua') {
            $d['gaji'] = Lingkup::terapkan(PeriodeGaji::withSum('slipGaji as bersih', 'bersih')->where('simulasi', false), $u)->latest('selesai')->limit(3)->get();
            $thr = $this->hariRayaBerikut();
            $d['thr'] = $thr;
        }
        if ($u->bisa('rekrutmen')) {
            $d['lamaran'] = Lamaran::where('tahap', 'masuk')->count();
        }
        if ($u->bisa('keterlibatan') && $u->lingkup() === 'semua') {
            $d['tiket'] = Tiket::whereNotIn('status', ['selesai'])->count();
        }

        return view('beranda', $d);
    }

    private function mendekat(User $u): array
    {
        $h = [];
        foreach (TugasHarian::mendekat(45, $u) as $jenis => $isi) {
            foreach ($isi as $x) {
                $k = $jenis === 'percobaan' ? $x : $x->karyawan;
                $t = ['kontrak' => 'selesai', 'percobaan' => 'akhir_percobaan'][$jenis] ?? 'kedaluwarsa';
                $sisa = (int) today()->diffInDays($x->$t);
                $h[] = ['sisa' => $sisa, 'tautan' => "/karyawan/{$k->id}?tab=".($jenis === 'dokumen' || $jenis === 'sertifikat' ? 'dokumen' : 'pekerjaan'), 'teks' => match ($jenis) {
                    'kontrak' => "Kontrak {$k->nama} berakhir", 'percobaan' => "Masa percobaan {$k->nama} selesai", 'dokumen' => "{$x->nama} {$k->nama} kedaluwarsa", default => "Sertifikat {$x->nama} {$k->nama} kedaluwarsa"
                }.' '.tgl($x->$t).($sisa === 0 ? ', hari ini' : ", {$sisa} hari lagi")];
            }
        }
        usort($h, fn ($a, $b) => $a['sisa'] <=> $b['sisa']);

        return array_slice($h, 0, 10);
    }

    private function hariRayaBerikut(): ?array
    {
        $l = HariLibur::where('jenis', 'nasional')->where('nama', 'like', '%Idul%itri%')->where('tanggal', '>=', today()->toDateString())->orderBy('tanggal')->first();

        return $l && $l->tanggal->diffInDays(today(), true) <= 90 ? ['hari' => $l->tanggal, 'batas' => $l->tanggal->copy()->subDays(Regulasi::pada($l->tanggal)->ambil('thr', 'hari_sebelum'))] : null;
    }

    public function cari(Request $r)
    {
        $q = trim((string) $r->query('q'));
        $u = $this->u();
        $menu = collect(Menu::untuk($u))->flatMap(fn ($g) => $g['isi'])->filter(fn ($m) => $q !== '' && str_contains(mb_strtolower($m[1]), mb_strtolower($q)))->values();
        $orang = $q !== '' && $u->bisa('karyawan') ? Lingkup::karyawan(Karyawan::with('jabatan', 'departemen'), $u)->where(fn ($w) => $w->where('nama', 'like', '%'.addcslashes($q, '%_\\').'%')->orWhere('nik_karyawan', 'like', addcslashes($q, '%_\\').'%'))->limit(20)->get() : collect();

        return view('cari', ['q' => $q, 'menu' => $menu, 'orang' => $orang]);
    }

    public function notifikasi()
    {
        $n = $this->u()->notifikasi()->limit(60)->get();
        $this->u()->notifikasi()->whereNull('dibaca_pada')->update(['dibaca_pada' => now()]);

        return view('notifikasi', ['n' => $n]);
    }
}
