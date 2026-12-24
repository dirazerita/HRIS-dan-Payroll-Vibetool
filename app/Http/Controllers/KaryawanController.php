<?php

namespace App\Http\Controllers;

use App\Dukungan\Lingkup;
use App\Dukungan\Qr;
use App\Layanan\Kehadiran;
use App\Layanan\Pemberitahuan;
use App\Layanan\PengelolaCuti;
use App\Layanan\TugasHarian;
use App\Models\DaftarTugas;
use App\Models\DaftarTugasButir;
use App\Models\JenisCuti;
use App\Models\Karyawan;
use App\Models\Pengaturan;
use App\Models\PenyelesaianAkhir;
use App\Models\Peran;
use App\Models\PeriodeGaji;
use App\Models\Surat;
use App\Models\TemplatSurat;
use App\Models\TokenApi;
use App\Models\User;
use App\Modul\Modul;
use App\Penggajian\HakKaryawan;
use App\Penggajian\MesinGaji;
use App\Penggajian\Regulasi;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class KaryawanController extends Controller
{
    public const TAB = ['profil' => 'Profil', 'pekerjaan' => 'Karier dan kontrak', 'keluarga' => 'Keluarga dan pendidikan', 'gaji' => 'Gaji', 'kehadiran' => 'Kehadiran dan cuti', 'kinerja' => 'Kinerja', 'dokumen' => 'Dokumen dan aset'];

    public function daftar(Request $r)
    {
        $this->harus('karyawan');
        $m = Modul::ambil('karyawan');
        $q = $m->saringan($m->kueri($this->u()), $r->query() + ['status' => 'aktif']);

        return view('karyawan.daftar', ['m' => $m, 'baris' => $q->paginate(30)->withQueryString(), 'kelola' => $this->u()->bisa('karyawan', 'kelola')]);
    }

    public function lihat(Request $r, int $id)
    {
        $this->harus('karyawan');
        $k = $this->dalamLingkup($id)->load(['perusahaan', 'departemen', 'jabatan.grade', 'lokasi', 'atasan', 'posisi', 'polaKerja', 'kelompokGaji', 'pusatBiaya']);
        $tab = array_key_exists($r->query('tab', 'profil'), self::TAB) ? $r->query('tab', 'profil') : 'profil';
        $gaji = $this->u()->bisa('gaji');
        if ($tab === 'gaji' && ! $gaji) {
            abort(403, 'Peran Anda tidak punya akses ke data gaji.');
        }
        $data = ['k' => $k, 'tab' => $tab, 'gaji' => $gaji, 'kelola' => $this->u()->bisa('karyawan', 'kelola'), 'm' => Modul::ambil('karyawan')->batasi($this->u()), 'user' => User::with('peran')->where('karyawan_id', $k->id)->first()];
        if ($tab === 'kehadiran') {
            $data['rekap'] = Kehadiran::rekap($k, today()->startOfMonth(), today());
            $data['saldo'] = JenisCuti::where('potong_saldo', true)->where('aktif', true)->get()->map(fn ($j) => [$j, PengelolaCuti::saldo($k, $j)]);
        }

        return view('karyawan.lihat', $data);
    }

    public function bagan(Request $r)
    {
        $this->harus('karyawan');
        $semua = Lingkup::karyawan(Karyawan::with('jabatan', 'departemen')->where('karyawan.status', 'aktif'), $this->u())->when($r->query('perusahaan_id'), fn ($q, $p) => $q->where('perusahaan_id', $p))->orderBy('nama')->get();
        $id = $semua->pluck('id')->flip();

        return view('karyawan.bagan', ['anak' => $semua->groupBy(fn ($k) => $k->atasan_id && isset($id[$k->atasan_id]) ? $k->atasan_id : 0), 'jumlah' => $semua->count()]);
    }

    public function buatAkun(Request $r, int $id)
    {
        $this->harus('karyawan', 'kelola');
        $k = $this->dalamLingkup($id);
        $bolehPeran = $this->u()->bisa('pengaturan', 'kelola');
        $d = $r->validate(['email' => 'required|email|unique:users,email', 'peran_id' => 'nullable|exists:peran,id']);
        abort_if(User::where('karyawan_id', $k->id)->exists(), 422, 'Karyawan ini sudah punya akun.');
        // Hanya pengelola sistem yang boleh memberi peran selain Karyawan.
        $peran = $bolehPeran && ! empty($d['peran_id']) ? $d['peran_id'] : Peran::where('nama', 'Karyawan')->value('id');
        $sandi = Str::password(12, true, true, false);
        User::create(['nama' => $k->nama, 'email' => Str::lower($d['email']), 'password' => $sandi, 'peran_id' => $peran, 'karyawan_id' => $k->id, 'wajib_ganti_sandi' => true]);

        return back()->with('ok', 'Akun dibuat. Berikan kata sandi sementara ini langsung ke karyawan.')->with('sandi_sementara', $sandi);
    }

    public function resetSandi(int $id)
    {
        $this->harus('karyawan', 'kelola');
        $k = $this->dalamLingkup($id);
        $u = User::with('peran')->where('karyawan_id', $k->id)->firstOrFail();
        abort_if($u->pengelola() && ! $this->u()->bisa('pengaturan', 'kelola'), 403, 'Kata sandi pengelola hanya bisa diatur ulang oleh pengelola sistem.');
        $sandi = Str::password(12, true, true, false);
        $u->update(['password' => $sandi, 'wajib_ganti_sandi' => true, 'remember_token' => Str::random(60)]);
        TokenApi::where('user_id', $u->id)->get()->each->delete();

        return back()->with('ok', 'Kata sandi diatur ulang.')->with('sandi_sementara', $sandi);
    }

    public function hapusWajah(int $id)
    {
        $this->harus('karyawan', 'kelola');
        $this->dalamLingkup($id)->update(['sidik_wajah' => null, 'izin_biometrik' => null]);

        return back()->with('ok', 'Data wajah sudah dihapus. Karyawan bisa mendaftar ulang dari halamannya.');
    }

    public function kartu(int $id)
    {
        $this->harus('karyawan');
        $k = $this->dalamLingkup($id)->load('perusahaan', 'jabatan', 'departemen');
        if (! $k->kode_kartu) {
            $k->update(['kode_kartu' => 'K'.strtoupper(Str::random(11))]);
        }

        return view('karyawan.kartu', ['k' => $k, 'qr' => Qr::svg($k->kode_kartu, 150)]);
    }

    // ---- Orientasi dan serah terima ----

    public function orientasi()
    {
        $this->harus('karyawan');

        return view('karyawan.orientasi', ['daftar' => Lingkup::terapkan(DaftarTugas::with('karyawan', 'daftarTugasButir'), $this->u())->orderByRaw("case when status = 'berjalan' then 0 else 1 end")->latest('mulai')->paginate(20), 'kelola' => $this->u()->bisa('karyawan', 'kelola')]);
    }

    public function mulaiOrientasi(Request $r)
    {
        $this->harus('karyawan', 'kelola');
        $d = $r->validate(['karyawan_id' => 'required|integer', 'jenis' => 'required|in:masuk,keluar']);
        $k = $this->dalamLingkup((int) $d['karyawan_id']);
        $t = TugasHarian::buatDaftarTugas($k, $d['jenis'], $d['jenis'] === 'masuk' ? $k->tanggal_masuk : ($k->tanggal_keluar ?? today()));

        return back()->with($t ? 'ok' : 'gagal', $t ? 'Daftar tugas dibuat.' : 'Belum ada templat untuk ini, atau daftarnya sudah berjalan.');
    }

    public function centangOrientasi(int $id)
    {
        $b = DaftarTugasButir::findOrFail($id);
        $d = $b->daftarTugas;
        abort_unless($d->karyawan_id === $this->u()->karyawan_id || ($this->u()->bisa('karyawan') && Lingkup::boleh($this->u(), $d->karyawan_id)), 404);
        $b->update(['selesai' => ! $b->selesai, 'selesai_oleh' => $b->selesai ? null : $this->u()->id, 'selesai_pada' => $b->selesai ? null : now()]);
        $d->update(['status' => $d->daftarTugasButir()->where('selesai', false)->exists() ? 'berjalan' : 'selesai']);

        return back();
    }

    // ---- Surat ----

    public function surat(Request $r)
    {
        $this->harus('karyawan');

        return view('karyawan.surat', ['surat' => Lingkup::terapkan(Surat::with('karyawan'), $this->u())->latest('id')->paginate(20), 'templat' => TemplatSurat::orderBy('nama')->get(), 'kelola' => $this->u()->bisa('karyawan', 'kelola'), 'karyawan' => (int) $r->query('karyawan_id')]);
    }

    public function buatSurat(Request $r)
    {
        $this->harus('karyawan', 'kelola');
        $d = $r->validate(['templat_surat_id' => 'required|exists:templat_surat,id', 'karyawan_id' => 'required|integer', 'tanggal' => 'required|date']);
        $k = $this->dalamLingkup((int) $d['karyawan_id']);
        $t = TemplatSurat::findOrFail($d['templat_surat_id']);
        $tgl = Carbon::parse($d['tanggal']);
        $urut = Surat::whereYear('tanggal', $tgl->year)->count() + 1;
        $romawi = ['', 'I', 'II', 'III', 'IV', 'V', 'VI', 'VII', 'VIII', 'IX', 'X', 'XI', 'XII'][$tgl->month];
        $nomor = strtr($t->nomor_format ?: '{urut}/HR/{bulan_romawi}/{tahun}', ['{urut}' => str_pad((string) $urut, 3, '0', STR_PAD_LEFT), '{bulan_romawi}' => $romawi, '{tahun}' => $tgl->year]);
        $kontrak = $k->kontrak()->where('status', 'aktif')->latest('mulai')->first();
        $isi = strtr($t->isi, ['{nama}' => $k->nama, '{nik}' => $k->nik_karyawan, '{jabatan}' => (string) $k->jabatan?->nama, '{departemen}' => (string) $k->departemen?->nama, '{perusahaan}' => $k->perusahaan->nama, '{alamat_perusahaan}' => (string) $k->perusahaan->alamat, '{kota}' => (string) $k->perusahaan->kota,
            '{tanggal_masuk}' => tgl($k->tanggal_masuk, 'D MMMM YYYY'), '{tanggal_keluar}' => tgl($k->tanggal_keluar, 'D MMMM YYYY'), '{gaji_pokok}' => $this->u()->bisa('gaji') ? rp($k->gaji_pokok) : '[gaji]', '{alamat}' => (string) ($k->alamat_domisili ?: $k->alamat_ktp), '{tanggal}' => tgl($tgl, 'D MMMM YYYY'), '{nomor}' => $nomor,
            '{penandatangan}' => (string) $k->perusahaan->penandatangan, '{jabatan_penandatangan}' => (string) $k->perusahaan->jabatan_penandatangan, '{status_kerja}' => $k->status_kerja, '{kontrak_mulai}' => tgl($kontrak?->mulai, 'D MMMM YYYY'), '{kontrak_selesai}' => tgl($kontrak?->selesai, 'D MMMM YYYY')]);
        $s = Surat::create(['templat_surat_id' => $t->id, 'karyawan_id' => $k->id, 'nomor' => $nomor, 'judul' => $t->nama, 'isi' => $isi, 'tanggal' => $tgl, 'kode_verifikasi' => strtoupper(Str::random(12))]);

        return redirect("/surat/{$s->id}")->with('ok', 'Surat dibuat sebagai draf. Periksa isinya sebelum diterbitkan.');
    }

    private function ambilSurat(int $id): Surat
    {
        $s = Surat::with('karyawan.perusahaan', 'karyawan.jabatan', 'ttdPerusahaanOleh')->findOrFail($id);
        $milik = $s->karyawan_id === $this->u()->karyawan_id && $s->status !== 'draf';
        abort_unless($milik || ($this->u()->bisa('karyawan') && Lingkup::boleh($this->u(), $s->karyawan_id)), 404);

        return $s;
    }

    public function lihatSurat(int $id)
    {
        $s = $this->ambilSurat($id);

        return view('karyawan.surat-lihat', ['s' => $s, 'kelola' => $this->u()->bisa('karyawan', 'kelola') && Lingkup::boleh($this->u(), $s->karyawan_id), 'milik' => $s->karyawan_id === $this->u()->karyawan_id]);
    }

    public function ubahSurat(Request $r, int $id)
    {
        $this->harus('karyawan', 'kelola');
        $s = $this->ambilSurat($id);
        abort_unless($s->status === 'draf', 422, 'Surat yang sudah terbit tidak bisa diubah.');
        $s->update($r->validate(['isi' => 'required|string|max:50000', 'judul' => 'required|string|max:190']));

        return back()->with('ok', 'Isi surat diperbarui.');
    }

    /** Menerbitkan mengunci isi surat dengan sidik SHA-256, lalu menunggu tanda tangan karyawan. */
    public function terbitkanSurat(int $id)
    {
        $this->harus('karyawan', 'kelola');
        $s = $this->ambilSurat($id);
        abort_unless($s->status === 'draf', 422, 'Surat ini sudah terbit.');
        $s->update(['status' => 'terbit', 'ttd_perusahaan_oleh' => $this->u()->id, 'ttd_perusahaan_pada' => now(), 'sidik_isi' => hash('sha256', $s->nomor.$s->isi)]);
        Pemberitahuan::kirim($s->karyawan, "{$s->judul} menunggu tanda tangan Anda", null, "/saya/surat/{$s->id}", true);

        return back()->with('ok', 'Surat diterbitkan dan dikirim ke karyawan.');
    }

    public function tandaTanganiSurat(Request $r, int $id)
    {
        $s = $this->ambilSurat($id);
        abort_unless($s->karyawan_id === $this->u()->karyawan_id && $s->status === 'terbit', 403);
        $d = $r->validate(['ttd' => ['required', 'string', 'max:300000', 'regex:~^data:image/png;base64,[A-Za-z0-9+/=]+$~'], 'setuju' => 'accepted'], ['ttd.required' => 'Gambar tanda tangan Anda dulu.', 'setuju.accepted' => 'Centang pernyataan sebelum menandatangani.']);
        if (hash('sha256', $s->nomor.$s->isi) !== $s->sidik_isi) {
            throw ValidationException::withMessages(['ttd' => 'Isi surat berubah sejak diterbitkan. Hubungi HR.']);
        }
        $s->update(['ttd_karyawan' => $d['ttd'], 'ttd_karyawan_pada' => now(), 'ttd_karyawan_ip' => $r->ip(), 'status' => 'selesai']);

        return back()->with('ok', 'Surat sudah ditandatangani.');
    }

    public function pdfSurat(int $id)
    {
        $s = $this->ambilSurat($id);

        return Pdf::loadView('pdf.surat', ['s' => $s, 'qr' => 'data:image/svg+xml;base64,'.base64_encode(Qr::svg(url("/verifikasi/{$s->kode_verifikasi}"), 90))])->setPaper('a4')->stream(Str::slug($s->judul.'-'.$s->karyawan->nama).'.pdf');
    }

    /** Halaman publik: hanya membuktikan surat itu asli, tanpa menampilkan isinya. */
    public function verifikasi(string $kode)
    {
        return view('publik.verifikasi', ['s' => Surat::with('karyawan.perusahaan')->where('kode_verifikasi', strtoupper($kode))->where('status', '!=', 'draf')->first()]);
    }

    // ---- PHK dan penyelesaian akhir ----

    public function phk(Request $r)
    {
        $this->harus('karyawan', 'kelola');
        $this->harus('gaji');
        $this->harusSemua();
        $tgl = $r->query('tanggal') ? Carbon::parse($r->query('tanggal')) : today();
        $h = new HakKaryawan(Regulasi::pada($tgl));
        $hasil = $k = null;
        if ($r->query('karyawan_id') && $r->query('alasan')) {
            $d = $r->validate(['karyawan_id' => 'required|integer', 'tanggal' => 'required|date', 'alasan' => 'required|string', 'ongkos_pulang' => 'nullable|integer|min:0', 'lain' => 'nullable|integer|min:0', 'uang_pisah' => 'nullable|integer|min:0']);
            $k = $this->dalamLingkup((int) $d['karyawan_id']);
            $hasil = $this->hitungPhk($k, $tgl, $d);
        }

        return view('karyawan.phk', ['alasan' => $h->daftarAlasan(), 'sumber' => Regulasi::pada($tgl)->sumber('pesangon'), 'tgl' => $tgl, 'hasil' => $hasil, 'k' => $k, 'riwayat' => Lingkup::terapkan(PenyelesaianAkhir::with('karyawan'), $this->u())->latest('id')->limit(20)->get()]);
    }

    private function hitungPhk(Karyawan $k, Carbon $tgl, array $d): array
    {
        $aturan = Regulasi::pada($tgl);
        $mesin = new MesinGaji(new PeriodeGaji(['perusahaan_id' => $k->perusahaan_id, 'mulai' => $tgl->copy()->startOfMonth(), 'selesai' => $tgl, 'tanggal_bayar' => $tgl, 'tahun' => $tgl->year, 'bulan' => $tgl->month, 'jenis' => 'gaji']));
        $dasar = $mesin->dasar($k->load('perusahaan', 'polaKerja', 'komponenKaryawan'));
        $sisa = JenisCuti::where('potong_saldo', true)->where('bisa_diuangkan', true)->get()->sum(fn ($j) => max(0, PengelolaCuti::saldo($k, $j, $tgl->year)['sisa']));
        $tahun = $k->tanggal_masuk->diffInYears($tgl);
        $h = (new HakKaryawan($aturan))->phk($d['alasan'], $dasar['pokok'] + $dasar['tetap'], $tahun, (int) floor($sisa), ($k->perusahaan->pola_hari >= 6 ? 25 : 21), (int) ($d['ongkos_pulang'] ?? 0), (int) ($d['lain'] ?? 0), (int) ($d['uang_pisah'] ?? 0));

        return [...$h, 'upah' => $dasar['pokok'] + $dasar['tetap'], 'masa_kerja' => HakKaryawan::bulanPenuh($k->tanggal_masuk, $tgl), 'sisa_cuti' => floor($sisa), 'pkwt' => $k->status_kerja === 'PKWT'];
    }

    public function simpanPhk(Request $r)
    {
        $this->harus('karyawan', 'kelola');
        $this->harus('gaji');
        $this->harusSemua();
        $d = $r->validate(['karyawan_id' => 'required|integer', 'tanggal' => 'required|date', 'alasan' => 'required|string', 'ongkos_pulang' => 'nullable|integer|min:0', 'lain' => 'nullable|integer|min:0', 'uang_pisah' => 'nullable|integer|min:0']);
        $k = $this->dalamLingkup((int) $d['karyawan_id']);
        $tgl = Carbon::parse($d['tanggal']);
        $h = $this->hitungPhk($k, $tgl, $d);
        PenyelesaianAkhir::create(['karyawan_id' => $k->id, 'tanggal' => $tgl, 'alasan' => $h['alasan'], 'rincian' => $h, 'total' => $h['total'], 'pph' => $h['pph'], 'bersih' => $h['bersih'], 'dibuat_oleh' => $this->u()->id]);
        $k->update(['tanggal_keluar' => $tgl, 'alasan_keluar' => mb_substr($h['alasan'], 0, 190)]);
        TugasHarian::buatDaftarTugas($k, 'keluar', $tgl);

        return redirect('/phk')->with('ok', "Penyelesaian akhir {$k->nama} disimpan sebagai draf. Tanggal keluar dicatat ".tgl($tgl).'.');
    }

    public function setujuiPhk(int $id)
    {
        $this->harus('gaji_setujui', 'kelola');
        $p = PenyelesaianAkhir::findOrFail($id);
        $this->dalamLingkup($p->karyawan_id);
        abort_unless($p->status === 'draf', 404);
        if ($p->dibuat_oleh === $this->u()->id && Pengaturan::nyala('gaji_dua_orang')) {
            throw ValidationException::withMessages(['status' => 'Penyelesaian akhir harus disetujui orang lain, bukan yang menghitungnya.']);
        }
        $p->update(['status' => 'disetujui', 'disetujui_oleh' => $this->u()->id]);

        return back()->with('ok', 'Penyelesaian akhir disetujui. Pembayarannya dilakukan di luar periode gaji, dengan PPh 21 final.');
    }

    public function direktori(Request $r)
    {
        $u = $this->u();
        $k = $u->karyawan ?? abort(404);
        $q = trim((string) $r->query('cari'));

        return view('saya.direktori', ['orang' => Karyawan::with('jabatan', 'departemen')->where('status', 'aktif')->where('perusahaan_id', $k->perusahaan_id)->when($q !== '', fn ($w) => $w->where('nama', 'like', '%'.addcslashes($q, '%_\\').'%'))->orderBy('nama')->paginate(40)->withQueryString()]);
    }
}
