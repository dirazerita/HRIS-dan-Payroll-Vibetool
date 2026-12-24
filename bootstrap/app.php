<?php

use App\Http\Middleware\AkunAktif;
use App\Http\Middleware\KunciApi;
use App\Http\Middleware\RuangKerja;
use App\Http\Middleware\Siapkan;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(web: __DIR__.'/../routes/web.php', api: __DIR__.'/../routes/api.php', commands: __DIR__.'/../routes/console.php', health: '/up')
    ->withMiddleware(function (Middleware $m): void {
        $m->append(Siapkan::class);
        $m->alias(['aktif' => AkunAktif::class, 'ruang' => RuangKerja::class, 'kunci' => KunciApi::class]);
        $m->validateCsrfTokens(except: ['iclock/*']);
        $m->redirectGuestsTo('/masuk');
        $m->redirectUsersTo('/');
        $m->trustProxies(at: env('PROXY_TEPERCAYA') ? explode(',', env('PROXY_TEPERCAYA')) : null);
    })
    ->withExceptions(function (Exceptions $e): void {
        $e->shouldRenderJsonWhen(fn (Request $r) => $r->is('api/*') || $r->expectsJson());
    })->create();
