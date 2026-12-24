<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Karyawan biasa diarahkan ke halamannya sendiri. */
class RuangKerja
{
    public function handle(Request $r, Closure $lanjut): Response
    {
        if (! $r->user()->pengelola()) {
            return $r->is('/') ? redirect('/saya') : abort(403, 'Halaman ini untuk pengelola HR.');
        }

        return $lanjut($r);
    }
}
