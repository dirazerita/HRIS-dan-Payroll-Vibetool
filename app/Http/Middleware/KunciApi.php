<?php

namespace App\Http\Middleware;

use App\Models\TokenApi;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Token "Bearer hris_..." untuk aplikasi HP (jenis hp) dan integrasi (jenis integrasi, dengan daftar hak). */
class KunciApi
{
    public function handle(Request $r, Closure $lanjut, string $jenis, ?string $hak = null): Response
    {
        $t = TokenApi::with('user.peran', 'user.karyawan')->where('sidik', hash('sha256', (string) $r->bearerToken()))->where('jenis', $jenis)->first();
        if (! $r->bearerToken() || ! $t || ($t->kedaluwarsa && $t->kedaluwarsa->isPast()) || ! $t->user?->aktif) {
            return response()->json(['message' => 'Sesi habis. Masuk lagi.'], 401);
        }
        if ($hak && ! in_array($hak, $t->kemampuan ?? [], true)) {
            return response()->json(['message' => "Kunci ini tidak punya hak {$hak}."], 403);
        }
        auth()->setUser($t->user);
        $r->attributes->set('token_api', $t);
        if (! $t->terakhir_pakai || $t->terakhir_pakai->lt(now()->subMinutes(5))) {
            $t->forceFill(['terakhir_pakai' => now()])->saveQuietly();
        }

        return $lanjut($r);
    }
}
