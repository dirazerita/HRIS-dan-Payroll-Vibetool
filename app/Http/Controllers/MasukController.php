<?php

namespace App\Http\Controllers;

use App\Dukungan\Audit;
use App\Dukungan\Qr;
use App\Dukungan\Totp;
use App\Models\Pengaturan;
use App\Models\PesanKeluar;
use App\Models\TokenApi;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as AturanSandi;
use Illuminate\Validation\ValidationException;

class MasukController extends Controller
{
    public function formulir()
    {
        return view('masuk.masuk');
    }

    public function masuk(Request $r)
    {
        $d = $r->validate(['email' => 'required|email', 'password' => 'required|string'], [], ['password' => 'kata sandi']);
        $kunci = 'masuk:'.Str::lower($d['email']).'|'.$r->ip();
        if (RateLimiter::tooManyAttempts($kunci, 5)) {
            throw ValidationException::withMessages(['email' => 'Terlalu banyak percobaan. Coba lagi dalam '.ceil(RateLimiter::availableIn($kunci) / 60).' menit.']);
        }
        $u = User::where('email', Str::lower($d['email']))->first();
        if (! $u || ! Hash::check($d['password'], $u->password) || ! $u->aktif) {
            RateLimiter::hit($kunci, 300);
            Audit::tulis('gagal masuk', 'users', $u?->id);
            throw ValidationException::withMessages(['email' => 'Email atau kata sandi salah.']);
        }
        RateLimiter::clear($kunci);

        return $this->langkahDua($r, $u, $r->boolean('ingat'));
    }

    private function langkahDua(Request $r, User $u, bool $ingat)
    {
        if ($u->totp_aktif) {
            $r->session()->put('masuk_2fa', ['id' => $u->id, 'ingat' => $ingat, 'sampai' => now()->addMinutes(10)->timestamp]);

            return redirect('/masuk/kode');
        }

        return $this->selesai($r, $u, $ingat);
    }

    // ---- Masuk dengan Google (OpenID Connect) ----

    public function google(Request $r)
    {
        abort_unless(Pengaturan::nyala('google_aktif'), 404);
        $r->session()->put('google_state', $s = Str::random(40));

        return redirect('https://accounts.google.com/o/oauth2/v2/auth?'.http_build_query(array_filter(['client_id' => Pengaturan::ambil('google_id'), 'redirect_uri' => url('/masuk/google/kembali'), 'response_type' => 'code', 'scope' => 'openid email', 'state' => $s, 'prompt' => 'select_account', 'hd' => Pengaturan::ambil('google_domain')])));
    }

    public function googleKembali(Request $r)
    {
        abort_unless(Pengaturan::nyala('google_aktif'), 404);
        $s = (string) $r->session()->pull('google_state');
        if ($s === '' || ! hash_equals($s, (string) $r->query('state')) || ! $r->query('code')) {
            return redirect('/masuk')->with('gagal', 'Masuk dengan Google dibatalkan.');
        }
        $email = rescue(function () use ($r) {
            $t = Http::asForm()->timeout(15)->post('https://oauth2.googleapis.com/token', ['code' => (string) $r->query('code'), 'client_id' => Pengaturan::ambil('google_id'), 'client_secret' => Pengaturan::ambil('google_rahasia'), 'redirect_uri' => url('/masuk/google/kembali'), 'grant_type' => 'authorization_code'])->throw()->json('access_token');
            $p = Http::withToken($t)->timeout(15)->get('https://openidconnect.googleapis.com/v1/userinfo')->throw()->json();
            $d = Pengaturan::ambil('google_domain');

            return ($p['email_verified'] ?? false) === true && (! $d || strcasecmp((string) ($p['hd'] ?? ''), $d) === 0) ? Str::lower((string) $p['email']) : null;
        });
        // Akun tidak dibuat otomatis: emailnya harus sudah didaftarkan HR.
        $u = $email ? User::where('email', $email)->where('aktif', true)->first() : null;
        if (! $u) {
            Audit::tulis('gagal masuk', 'users', null, null, ['lewat' => 'Google']);

            return redirect('/masuk')->with('gagal', $email ? 'Akun Google itu belum terdaftar di aplikasi ini. Hubungi HR.' : 'Akun Google itu tidak bisa dipakai. Coba akun lain.');
        }

        return $this->langkahDua($r, $u, false);
    }

    private function selesai(Request $r, User $u, bool $ingat)
    {
        Auth::login($u, $ingat);
        $r->session()->regenerate();
        $u->forceFill(['masuk_terakhir' => now()])->saveQuietly();
        Audit::tulis('masuk', 'users', $u->id);

        return redirect()->intended($u->pengelola() ? '/' : '/saya');
    }

    public function kode(Request $r)
    {
        abort_unless($r->session()->has('masuk_2fa'), 404);

        return view('masuk.kode');
    }

    public function periksaKode(Request $r)
    {
        $s = $r->session()->get('masuk_2fa');
        if (! $s || $s['sampai'] < now()->timestamp) {
            return redirect('/masuk')->with('gagal', 'Waktu habis. Masuk lagi dari awal.');
        }
        $kode = (string) $r->validate(['kode' => 'required|string|max:20'])['kode'];
        $u = User::findOrFail($s['id']);
        $batas = "kode:{$u->id}";
        if (RateLimiter::tooManyAttempts($batas, 5)) {
            throw ValidationException::withMessages(['kode' => 'Terlalu banyak percobaan. Coba lagi beberapa menit lagi.']);
        }
        $langkah = Totp::cocok($u->totp_rahasia, $kode);
        $cadangan = $u->kode_cadangan ?? [];
        // Satu kode hanya berlaku sekali.
        if ($langkah && Cache::add("totp:{$u->id}:{$langkah}", 1, 120)) {
            $sah = true;
        } elseif (in_array($c = strtoupper(trim($kode)), $cadangan, true)) {
            $u->update(['kode_cadangan' => array_values(array_diff($cadangan, [$c]))]);
            $sah = true;
        } else {
            $sah = false;
        }
        if (! $sah) {
            RateLimiter::hit($batas, 300);
            throw ValidationException::withMessages(['kode' => 'Kode salah atau sudah dipakai.']);
        }
        RateLimiter::clear($batas);
        $r->session()->forget('masuk_2fa');

        return $this->selesai($r, $u, $s['ingat']);
    }

    public function keluar(Request $r)
    {
        Audit::tulis('keluar', 'users', auth()->id());
        Auth::logout();
        $r->session()->invalidate();
        $r->session()->regenerateToken();

        return redirect('/masuk');
    }

    public function lupa()
    {
        return view('masuk.lupa', ['email' => Pengaturan::nyala('email_aktif')]);
    }

    public function kirimTautan(Request $r)
    {
        $e = Str::lower($r->validate(['email' => 'required|email'])['email']);
        abort_unless(Pengaturan::nyala('email_aktif'), 404);
        if (RateLimiter::attempt('lupa:'.$r->ip(), 5, fn () => true, 900) && $u = User::where('email', $e)->where('aktif', true)->first()) {
            $t = Password::createToken($u);
            PesanKeluar::create(['saluran' => 'email', 'tujuan' => $u->email, 'judul' => 'Atur ulang kata sandi', 'isi' => "Buka tautan ini untuk membuat kata sandi baru. Berlaku 60 menit.\n\n".url("/sandi-baru/{$t}?email=".urlencode($u->email))."\n\nAbaikan email ini bila Anda tidak memintanya."]);
        }

        return back()->with('ok', 'Bila email itu terdaftar, tautan akan sampai dalam beberapa menit.');
    }

    public function sandiBaru(Request $r, string $token)
    {
        return view('masuk.sandi-baru', ['token' => $token, 'email' => $r->query('email')]);
    }

    public function simpanSandiBaru(Request $r)
    {
        $d = $r->validate(['token' => 'required', 'email' => 'required|email', 'password' => ['required', 'confirmed', AturanSandi::min(8)->letters()->numbers()]], [], ['password' => 'kata sandi']);
        $h = Password::reset([...$d, 'password_confirmation' => $r->input('password_confirmation')], fn (User $u, string $s) => $u->forceFill(['password' => $s, 'remember_token' => Str::random(60), 'wajib_ganti_sandi' => false])->save());

        return $h === Password::PASSWORD_RESET ? redirect('/masuk')->with('ok', 'Kata sandi sudah diganti. Silakan masuk.') : back()->with('gagal', 'Tautan sudah tidak berlaku. Minta tautan baru.');
    }

    public function akun(Request $r)
    {
        $u = $this->u();
        $rahasia = null;
        if (! $u->totp_aktif) {
            $rahasia = $r->session()->get('totp_baru') ?? Totp::rahasia();
            $r->session()->put('totp_baru', $rahasia);
        }

        return view('masuk.akun', ['u' => $u, 'rahasia' => $rahasia, 'qr' => $rahasia ? Qr::svg(Totp::alamat($rahasia, $u->email, Pengaturan::ambil('nama_aplikasi')), 180) : null]);
    }

    public function gantiSandi(Request $r)
    {
        $r->validate(['sandi_lama' => 'required|current_password', 'password' => ['required', 'confirmed', 'different:sandi_lama', AturanSandi::min(8)->letters()->numbers()]], ['sandi_lama.current_password' => 'Kata sandi lama salah.'], ['password' => 'kata sandi baru', 'sandi_lama' => 'kata sandi lama']);
        $this->u()->update(['password' => $r->password, 'wajib_ganti_sandi' => false]);
        Auth::logoutOtherDevices($r->password);
        TokenApi::where('user_id', $this->u()->id)->where('jenis', 'hp')->get()->each->delete();

        return redirect('/akun')->with('ok', 'Kata sandi sudah diganti. Perangkat lain dikeluarkan.');
    }

    public function nyalakan2fa(Request $r)
    {
        $kode = $r->validate(['kode' => 'required|string'])['kode'];
        $rahasia = $r->session()->get('totp_baru');
        if (! $rahasia || ! Totp::cocok($rahasia, $kode)) {
            throw ValidationException::withMessages(['kode' => 'Kode belum cocok. Pastikan jam HP Anda otomatis.']);
        }
        $cadangan = array_map(fn () => strtoupper(Str::random(4).'-'.Str::random(4)), range(1, 8));
        $this->u()->update(['totp_rahasia' => $rahasia, 'totp_aktif' => true, 'kode_cadangan' => $cadangan]);
        $r->session()->forget('totp_baru');

        return redirect('/akun')->with('ok', 'Verifikasi dua langkah aktif.')->with('cadangan', $cadangan);
    }

    public function matikan2fa(Request $r)
    {
        $r->validate(['sandi_lama' => 'required|current_password'], ['sandi_lama.current_password' => 'Kata sandi salah.']);
        $this->u()->update(['totp_rahasia' => null, 'totp_aktif' => false, 'kode_cadangan' => null]);

        return redirect('/akun')->with('ok', 'Verifikasi dua langkah dimatikan.');
    }
}
