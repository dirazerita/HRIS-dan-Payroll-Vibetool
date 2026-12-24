<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class AkunAktif
{
    public function handle(Request $r, Closure $lanjut): Response
    {
        $u = $r->user();
        if ($u && ! $u->aktif) {
            Auth::logout();
            $r->session()->invalidate();

            return redirect('/masuk')->with('gagal', 'Akun ini sudah dinonaktifkan. Hubungi HR.');
        }
        if ($u?->wajib_ganti_sandi && ! $r->is('akun', 'akun/*', 'keluar')) {
            return redirect('/akun')->with('gagal', 'Ganti kata sandi sementara Anda dulu.');
        }

        return $lanjut($r);
    }
}
