<?php

namespace App\Http\Middleware;

use App\Dukungan\Lingkup;
use App\Dukungan\Menu;
use App\Layanan\Kehadiran;
use App\Penggajian\Regulasi;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class Siapkan
{
    public function handle(Request $r, Closure $lanjut): Response
    {
        Lingkup::segarkan();
        Menu::segarkan();
        Kehadiran::segarkan();
        Regulasi::segarkan();
        $h = $lanjut($r);
        $h->headers->set('X-Frame-Options', 'SAMEORIGIN');
        $h->headers->set('X-Content-Type-Options', 'nosniff');
        $h->headers->set('Referrer-Policy', 'same-origin');
        $h->headers->set('Permissions-Policy', 'camera=(self), geolocation=(self), microphone=()');
        if ($r->isSecure()) {
            $h->headers->set('Strict-Transport-Security', 'max-age=31536000');
        }

        return $h;
    }
}
