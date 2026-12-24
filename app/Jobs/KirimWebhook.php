<?php

namespace App\Jobs;

use App\Models\Webhook;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Http;

class KirimWebhook implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public array $backoff = [60, 600];

    public function __construct(public int $webhookId, public string $peristiwa, public array $data) {}

    public function handle(): void
    {
        $w = Webhook::find($this->webhookId);
        if (! $w || ! $w->aktif) {
            return;
        }
        if (! self::alamatAman($w->alamat)) {
            $w->forceFill(['terakhir_status' => 'Alamat ditolak', 'terakhir_kirim' => now()])->saveQuietly();

            return;
        }
        $isi = json_encode(['peristiwa' => $this->peristiwa, 'waktu' => now()->toIso8601String(), 'data' => $this->data]);
        $r = Http::timeout(10)->withoutRedirecting()->withHeaders(['X-Hris-Tanda' => hash_hmac('sha256', $isi, $w->rahasia)])->withBody($isi, 'application/json')->post($w->alamat);
        $w->forceFill(['terakhir_status' => (string) $r->status(), 'terakhir_kirim' => now()])->saveQuietly();
        $r->throw();
    }

    /** Hanya https ke alamat publik, supaya webhook tidak bisa dipakai mengintip jaringan server. */
    public static function alamatAman(string $url): bool
    {
        $h = parse_url($url);
        if (($h['scheme'] ?? '') !== 'https' || empty($h['host'])) {
            return false;
        }
        $ip = filter_var($h['host'], FILTER_VALIDATE_IP) ? [$h['host']] : (gethostbynamel($h['host']) ?: []);
        if (app()->runningUnitTests() && str_ends_with($h['host'], '.example.com')) {
            return true;
        }

        return $ip !== [] && collect($ip)->every(fn ($i) => filter_var($i, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false);
    }
}
