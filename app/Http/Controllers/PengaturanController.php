<?php

namespace App\Http\Controllers;

use App\Dukungan\Audit;
use App\Layanan\Pemberitahuan;
use App\Models\AuditLog;
use App\Models\Karyawan;
use App\Models\Lokasi;
use App\Models\Pengaturan;
use App\Models\Peran;
use App\Models\Perusahaan;
use App\Models\PesanKeluar;
use App\Models\TokenApi;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class PengaturanController extends Controller
{
    /** Kunci pengaturan => aturan isian. Yang tidak ada di sini tidak bisa diubah lewat formulir. */
    private const KUNCI = [
        'nama_aplikasi' => 'required|string|max:60', 'absen_foto' => 'boolean', 'absen_lokasi' => 'required|in:tandai,tolak', 'absen_wajah' => 'required|in:mati,tandai,tolak', 'ambang_wajah' => 'required|numeric|between:0.3,0.8', 'absen_akurasi_maks' => 'required|integer|between:10,5000',
        'potong_alpa' => 'boolean', 'gaji_dua_orang' => 'boolean', 'batas_potongan_persen' => 'required|integer|between:0,50', 'ambang_perubahan_gaji' => 'required|integer|between:1,500', 'kiosk_aktif' => 'boolean', 'lacak_lokasi' => 'boolean', 'gaji_di_muka_persen' => 'required|integer|between:0,100', 'gaji_di_muka_biaya' => 'required|integer|min:0',
        'hapus_pelamar_bulan' => 'required|integer|between:1,60', 'hapus_jejak_hari' => 'required|integer|between:1,730', 'hapus_foto_absen_bulan' => 'required|integer|between:1,60',
        'akun_beban_gaji' => 'required|string|max:20', 'akun_utang_gaji' => 'required|string|max:20', 'akun_utang_pph' => 'required|string|max:20', 'akun_utang_bpjs' => 'required|string|max:20', 'akun_beban_bpjs' => 'required|string|max:20', 'akun_piutang_karyawan' => 'required|string|max:20',
        'email_aktif' => 'boolean', 'email_host' => 'required_if:email_aktif,1|nullable|string|max:190', 'email_port' => 'nullable|integer|between:1,65535', 'email_pengguna' => 'required_if:email_aktif,1|nullable|string|max:190', 'email_sandi' => 'nullable|string|max:300', 'email_pengirim' => 'nullable|email',
        'wa_aktif' => 'boolean', 'wa_penyedia' => 'required|in:fonnte,cloud_api', 'wa_token' => 'nullable|string|max:1000', 'wa_nomor_id' => 'nullable|string|max:60', 'ai_aktif' => 'boolean', 'ai_model' => 'required|string|max:60|regex:/^[a-z0-9.\-]+$/', 'ai_kunci' => 'nullable|string|max:300',
        'google_aktif' => 'boolean', 'google_id' => 'required_if:google_aktif,1|nullable|string|max:300', 'google_rahasia' => 'nullable|string|max:300', 'google_domain' => 'nullable|string|max:190|regex:/^[a-z0-9.\-]+$/',
    ];

    public function umum()
    {
        $this->harus('pengaturan');
        $this->harusSemua();

        return view('pengaturan.umum', ['n' => fn ($k) => Pengaturan::ambil($k), 'kios' => Lokasi::where('aktif', true)->get(), 'gagal' => PesanKeluar::where('status', 'gagal')->latest('id')->limit(5)->get(), 'antre' => PesanKeluar::where('status', 'menunggu')->count(), 'kelola' => $this->u()->bisa('pengaturan', 'kelola')]);
    }

    public function simpan(Request $r)
    {
        $this->harus('pengaturan', 'kelola');
        $this->harusSemua();
        $aturan = array_intersect_key(self::KUNCI, $r->all());
        $d = $r->validate($aturan, ['required_if' => 'Isi :attribute dulu sebelum menyalakan.'], ['google_id' => 'ID klien Google', 'google_domain' => 'domain', 'email_host' => 'server SMTP', 'email_pengguna' => 'nama pengguna SMTP']);
        foreach (['wa_aktif' => 'wa_token', 'ai_aktif' => 'ai_kunci', 'email_aktif' => 'email_sandi', 'google_aktif' => 'google_rahasia'] as $nyala => $kunci) {
            if ($r->boolean($nyala) && blank($d[$kunci] ?? null) && blank(Pengaturan::ambil($kunci))) {
                throw ValidationException::withMessages([$kunci => 'Isi kuncinya dulu sebelum menyalakan.']);
            }
        }
        foreach ($d as $k => $v) {
            if (in_array($k, Pengaturan::RAHASIA, true) && blank($v)) {
                continue;
            }
            Pengaturan::simpan($k, self::KUNCI[$k] === 'boolean' ? ($v ? '1' : '0') : (string) $v);
        }

        return back()->with('ok', 'Pengaturan disimpan.');
    }

    public function cobaPesan(Request $r)
    {
        $this->harus('pengaturan', 'kelola');
        $this->harusSemua();
        $s = $r->validate(['saluran' => 'required|in:email,wa'])['saluran'];
        $ke = $s === 'email' ? $this->u()->email : $this->u()->karyawan?->telepon;
        if (! Pengaturan::nyala("{$s}_aktif") || ! $ke) {
            return back()->with('gagal', $ke ? 'Saluran ini belum dinyalakan.' : 'Nomor telepon Anda belum ada di data karyawan.');
        }
        $p = PesanKeluar::create(['saluran' => $s, 'tujuan' => $ke, 'judul' => 'Pesan percobaan', 'isi' => 'Pengaturan pesan sudah benar.']);
        Pemberitahuan::kirimAntrean(200);
        $p->refresh();

        return back()->with($p->status === 'terkirim' ? 'ok' : 'gagal', $p->status === 'terkirim' ? "Pesan percobaan terkirim ke {$ke}." : 'Belum terkirim: '.($p->galat ?: 'masih antre'));
    }

    // ---- Pengguna ----

    public function pengguna(Request $r)
    {
        $this->harus('pengaturan');
        $this->harusSemua();

        return view('pengaturan.pengguna', ['daftar' => User::with('peran', 'karyawan')->when($r->query('cari'), fn ($q, $c) => $q->where(fn ($w) => $w->where('nama', 'like', "%{$c}%")->orWhere('email', 'like', "%{$c}%")))->orderBy('nama')->paginate(30)->withQueryString(), 'kelola' => $this->u()->bisa('pengaturan', 'kelola')]);
    }

    public function formPengguna(?int $id = null)
    {
        $this->harus('pengaturan', 'kelola');
        $this->harusSemua();

        return view('pengaturan.pengguna-form', ['x' => $id ? User::findOrFail($id) : new User(['aktif' => true]), 'peran' => Peran::orderBy('nama')->pluck('nama', 'id'), 'perusahaan' => Perusahaan::orderBy('nama')->pluck('nama', 'id'), 'karyawan' => Karyawan::where('status', 'aktif')->whereNotIn('id', User::whereNotNull('karyawan_id')->when($id, fn ($q) => $q->where('id', '!=', $id))->pluck('karyawan_id'))->orderBy('nama')->pluck('nama', 'id')]);
    }

    /** Pengguna tidak boleh memberi hak yang lebih besar dari haknya sendiri. */
    private function bolehMemberi(Peran $p): void
    {
        foreach ($p->izin ?? [] as $k => $v) {
            $cukup = $k === '*' ? ($this->u()->peran->izin['*'] ?? null) === 'kelola' : $this->u()->bisa($k, $v);
            abort_unless($cukup, 403, 'Peran itu punya hak yang tidak Anda miliki.');
        }
    }

    public function simpanPengguna(Request $r, ?int $id = null)
    {
        $this->harus('pengaturan', 'kelola');
        $this->harusSemua();
        $x = $id ? User::with('peran')->findOrFail($id) : new User;
        $d = $r->validate(['nama' => 'required|string|max:190', 'email' => ['required', 'email', Rule::unique('users', 'email')->ignore($id)], 'peran_id' => 'required|exists:peran,id', 'karyawan_id' => ['nullable', 'exists:karyawan,id', Rule::unique('users', 'karyawan_id')->ignore($id)], 'perusahaan_akses' => 'nullable|array', 'perusahaan_akses.*' => 'exists:perusahaan,id', 'aktif' => 'nullable|boolean']);
        $peran = Peran::findOrFail($d['peran_id']);
        $this->bolehMemberi($peran);
        $id && $x->peran && $this->bolehMemberi($x->peran);
        if ($id === $this->u()->id && (! $r->boolean('aktif') || $peran->id !== $x->peran_id)) {
            throw ValidationException::withMessages(['peran_id' => 'Anda tidak bisa mengubah peran atau menonaktifkan akun sendiri.']);
        }
        // Pengelola dengan akses terbatas tidak bisa memberi akses ke perusahaan lain.
        $akses = array_map('intval', $d['perusahaan_akses'] ?? []);
        if ($punya = $this->u()->perusahaan_akses) {
            $akses = array_values(array_intersect($akses, $punya)) ?: $punya;
        }
        $x->fill(['nama' => $d['nama'], 'email' => Str::lower($d['email']), 'peran_id' => $peran->id, 'karyawan_id' => $d['karyawan_id'] ?? null, 'perusahaan_akses' => $akses ?: null, 'aktif' => $r->boolean('aktif')]);
        $sandi = null;
        if (! $id) {
            $x->password = $sandi = Str::password(12, true, true, false);
            $x->wajib_ganti_sandi = true;
        }
        $x->save();
        if (! $x->aktif) {
            TokenApi::where('user_id', $x->id)->get()->each->delete();
        }

        return redirect('/pengguna')->with('ok', 'Pengguna disimpan.')->with('sandi_sementara', $sandi);
    }

    public function resetPengguna(Request $r, int $id)
    {
        $this->harus('pengaturan', 'kelola');
        $this->harusSemua();
        $x = User::with('peran')->findOrFail($id);
        $x->peran && $this->bolehMemberi($x->peran);
        if ($r->input('aksi') === '2fa') {
            $x->update(['totp_aktif' => false, 'totp_rahasia' => null, 'kode_cadangan' => null]);

            return back()->with('ok', 'Verifikasi dua langkah dimatikan untuk '.$x->nama.'.');
        }
        $sandi = Str::password(12, true, true, false);
        $x->update(['password' => $sandi, 'wajib_ganti_sandi' => true, 'remember_token' => Str::random(60)]);
        TokenApi::where('user_id', $x->id)->get()->each->delete();

        return back()->with('ok', 'Kata sandi diatur ulang.')->with('sandi_sementara', $sandi);
    }

    // ---- Peran ----

    public function peran()
    {
        $this->harus('pengaturan');
        $this->harusSemua();

        return view('pengaturan.peran', ['daftar' => Peran::orderBy('id')->get()->map(fn ($p) => [$p, User::where('peran_id', $p->id)->count()]), 'kelola' => $this->u()->bisa('pengaturan', 'kelola')]);
    }

    public function formPeran(?int $id = null)
    {
        $this->harus('pengaturan', 'kelola');
        $this->harusSemua();

        return view('pengaturan.peran-form', ['x' => $id ? Peran::findOrFail($id) : new Peran(['lingkup' => 'semua', 'izin' => []])]);
    }

    public function simpanPeran(Request $r, ?int $id = null)
    {
        $this->harus('pengaturan', 'kelola');
        $this->harusSemua();
        $x = $id ? Peran::findOrFail($id) : new Peran;
        if (isset($x->izin['*'])) {
            throw ValidationException::withMessages(['nama' => 'Peran pemilik tidak bisa diubah, supaya selalu ada yang bisa membuka semua halaman.']);
        }
        $d = $r->validate(['nama' => ['required', 'string', 'max:100', Rule::unique('peran', 'nama')->ignore($id)], 'lingkup' => 'required|in:semua,tim,sendiri', 'izin' => 'nullable|array', 'izin.*' => 'nullable|in:lihat,kelola']);
        $x->fill(['nama' => $x->bawaan ? $x->nama : $d['nama'], 'lingkup' => $d['lingkup'], 'izin' => array_filter(array_intersect_key($d['izin'] ?? [], Peran::IZIN))]);
        $this->bolehMemberi($x);
        if ($id === $this->u()->peran_id && ! $x->isClean('izin') && ($x->izin['pengaturan'] ?? '') !== 'kelola') {
            throw ValidationException::withMessages(['izin' => 'Peran Anda sendiri harus tetap bisa mengelola pengaturan.']);
        }
        $x->save();

        return redirect('/peran')->with('ok', 'Peran disimpan.');
    }

    public function hapusPeran(int $id)
    {
        $this->harus('pengaturan', 'kelola');
        $this->harusSemua();
        $x = Peran::findOrFail($id);
        if ($x->bawaan || User::where('peran_id', $id)->exists()) {
            return back()->with('gagal', 'Peran bawaan atau yang masih dipakai tidak bisa dihapus.');
        }
        $x->delete();

        return redirect('/peran')->with('ok', 'Peran dihapus.');
    }

    // ---- Kunci API ----

    public const KEMAMPUAN = ['karyawan:baca' => ['Baca data karyawan', 'karyawan'], 'kehadiran:baca' => ['Baca kehadiran', 'kehadiran'], 'kehadiran:tulis' => ['Kirim catatan absen', 'kehadiran'], 'cuti:baca' => ['Baca cuti', 'cuti'], 'gaji:baca' => ['Baca hasil gaji', 'gaji'], 'rekrutmen:baca' => ['Baca lamaran', 'rekrutmen']];

    public function token()
    {
        $this->harus('pengaturan', 'kelola');
        $this->harusSemua();

        return view('pengaturan.token', ['daftar' => TokenApi::with('user')->where('jenis', 'integrasi')->latest('id')->get(), 'kemampuan' => array_filter(self::KEMAMPUAN, fn ($k) => $this->u()->bisa($k[1]))]);
    }

    public function buatToken(Request $r)
    {
        $this->harus('pengaturan', 'kelola');
        $this->harusSemua();
        $d = $r->validate(['nama' => 'required|string|max:100', 'kemampuan' => 'required|array|min:1', 'kemampuan.*' => Rule::in(array_keys(array_filter(self::KEMAMPUAN, fn ($k) => $this->u()->bisa($k[1])))), 'hari' => 'required|integer|in:30,90,365'], ['kemampuan.required' => 'Pilih paling sedikit satu hak.']);
        $t = 'hris_'.Str::random(48);
        TokenApi::create(['user_id' => $this->u()->id, 'nama' => $d['nama'], 'sidik' => hash('sha256', $t), 'kemampuan' => array_values($d['kemampuan']), 'jenis' => 'integrasi', 'kedaluwarsa' => now()->addDays((int) $d['hari'])]);

        return back()->with('ok', 'Kunci dibuat. Salin sekarang, karena hanya tampil sekali.')->with('kunci_api', $t);
    }

    public function hapusToken(int $id)
    {
        $this->harus('pengaturan', 'kelola');
        $this->harusSemua();
        TokenApi::where('jenis', 'integrasi')->findOrFail($id)->delete();

        return back()->with('ok', 'Kunci dicabut.');
    }

    // ---- Audit ----

    public function audit(Request $r)
    {
        $this->harus('audit');
        $this->harusSemua();
        $q = AuditLog::with('user')->when($r->query('objek'), fn ($w, $o) => $w->where('objek', $o))->when($r->query('objek_id'), fn ($w, $o) => $w->where('objek_id', (int) $o))->when($r->query('user_id'), fn ($w, $o) => $w->where('user_id', (int) $o))->when($r->query('aksi'), fn ($w, $o) => $w->where('aksi', $o))
            ->when($r->query('dari'), fn ($w, $o) => $w->where('created_at', '>=', $o))->when($r->query('sampai'), fn ($w, $o) => $w->where('created_at', '<=', $o.' 23:59:59'));

        return view('pengaturan.audit', ['daftar' => $q->latest('id')->paginate(50)->withQueryString(), 'objek' => AuditLog::distinct()->orderBy('objek')->pluck('objek'), 'aksi' => AuditLog::distinct()->orderBy('aksi')->pluck('aksi'), 'pengguna' => User::orderBy('nama')->pluck('nama', 'id')]);
    }
}
