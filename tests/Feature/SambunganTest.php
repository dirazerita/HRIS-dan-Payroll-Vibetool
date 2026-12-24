<?php

namespace Tests\Feature;

use App\Http\Controllers\SayaController;
use App\Jobs\KirimWebhook;
use App\Layanan\BacaStruk;
use App\Layanan\Pemberitahuan;
use App\Models\Cuti;
use App\Models\JenisCuti;
use App\Models\ObrolanAi;
use App\Models\Pengaturan;
use App\Models\PesanKeluar;
use App\Models\User;
use App\Models\Webhook;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SambunganTest extends TestCase
{
    use RefreshDatabase;

    public function test_masuk_dengan_google(): void
    {
        $this->get('/masuk/google')->assertNotFound();
        $this->sebagai('pemilik')->post('/pengaturan', ['google_aktif' => 1, 'google_id' => 'uji.apps'])->assertSessionHasErrors('google_rahasia');
        $this->sebagai('pemilik')->post('/pengaturan', ['google_aktif' => 1, 'google_id' => 'uji.apps', 'google_rahasia' => 'sangat-rahasia', 'google_domain' => 'contoh.test'])->assertSessionHasNoErrors();
        $this->assertStringNotContainsString('sangat-rahasia', (string) DB::table('pengaturan')->where('kunci', 'google_rahasia')->value('nilai'));
        $this->sebagai('pemilik')->get('/pengaturan')->assertOk()->assertDontSee('sangat-rahasia');
        $this->post('/keluar');
        $balas = ['email' => 'karyawan@contoh.test', 'email_verified' => true, 'hd' => 'contoh.test'];
        Http::fake(['oauth2.googleapis.com/*' => Http::response(['access_token' => 'x']), 'openidconnect.googleapis.com/*' => function () use (&$balas) {
            return Http::response($balas);
        }]);
        $mulai = function () {
            parse_str((string) parse_url($this->get('/masuk/google')->assertRedirect()->headers->get('location'), PHP_URL_QUERY), $q);

            return $q['state'];
        };
        $mulai();
        $this->get('/masuk/google/kembali?code=a&state=palsu')->assertRedirect('/masuk');
        $this->assertGuest();
        foreach ([['email_verified' => false], ['hd' => 'lain.test'], ['email' => 'asing@contoh.test']] as $ubah) {
            $asli = $balas;
            $balas = $ubah + $balas;
            $this->get('/masuk/google/kembali?code=a&state='.$mulai())->assertRedirect('/masuk')->assertSessionHas('gagal');
            $this->assertGuest();
            $balas = $asli;
        }
        $this->get('/masuk/google/kembali?code=a&state='.$mulai())->assertRedirect('/saya');
        $this->assertSame('karyawan@contoh.test', auth()->user()->email);
    }

    public function test_kalender_langganan(): void
    {
        $u = User::where('email', 'felix@contoh.test')->first();
        Cuti::create(['karyawan_id' => $this->orang('Citra')->id, 'jenis_cuti_id' => JenisCuti::where('kode', 'SAKIT')->value('id'), 'mulai' => '2026-12-28', 'selesai' => '2026-12-28', 'hari' => 1, 'status' => 'disetujui']);
        $t = SayaController::tautanIcal($u);
        $isi = $this->get($t)->assertOk()->getContent();
        $this->assertStringContainsString('BEGIN:VEVENT', $isi);
        $this->assertStringContainsString('tidak masuk', $isi);
        $this->assertStringNotContainsString(JenisCuti::where('kode', 'SAKIT')->value('nama'), $isi);
        $this->get(str_replace("/{$u->id}.ics", '/1.ics', $t))->assertForbidden();
        $u->update(['password' => 'kata-sandi-baru']);
        $this->get($t)->assertNotFound();
    }

    public function test_pembaca_struk(): void
    {
        $f = ['struk' => UploadedFile::fake()->image('struk.jpg', 40, 40)];
        $this->sebagai('karyawan')->post('/saya/klaim/baca', $f)->assertNotFound(); // mati sampai kunci diisi
        $this->sebagai('karyawan')->get('/saya/ajukan/klaim')->assertOk()->assertDontSee('Isi otomatis dari foto struk');
        Pengaturan::simpan('ai_kunci', 'uji');
        Pengaturan::simpan('ai_aktif', '1');
        $this->sebagai('karyawan')->get('/saya/ajukan/klaim')->assertOk()->assertSee('Isi otomatis dari foto struk');
        $this->assertSame(['tanggal' => '2026-12-20', 'penjual' => 'Toko', 'jumlah' => 25000], BacaStruk::rapikan(['tanggal' => '2026-12-20', 'penjual' => ' Toko ', 'nomor_struk' => null, 'jumlah' => 25000]));
        $this->assertNull(BacaStruk::rapikan(['tanggal' => '2030-01-01', 'penjual' => '', 'nomor_struk' => null, 'jumlah' => -5]));
        $this->assertNull(BacaStruk::rapikan('bukan json'));
    }

    /** Permintaan ke layanan AI dibentuk benar, dan jawabannya dibaca benar. Tidak ada yang benar-benar dikirim. */
    public function test_permintaan_ai(): void
    {
        Pengaturan::simpan('ai_kunci', 'kunci-uji');
        Pengaturan::simpan('ai_aktif', '1');
        $jejak = [];
        $balas = fn (string $teks, string $henti = 'end_turn') => new Response(200, ['Content-Type' => 'application/json'], json_encode(['id' => 'msg_1', 'type' => 'message', 'role' => 'assistant', 'model' => 'claude-haiku-5-5', 'content' => [['type' => 'text', 'text' => $teks]], 'stop_reason' => $henti, 'stop_sequence' => null, 'usage' => ['input_tokens' => 1, 'output_tokens' => 1]]));
        $tumpuk = HandlerStack::create(new MockHandler([$balas('{"tanggal":"2026-12-20","penjual":"Toko Contoh","nomor_struk":null,"jumlah":125000}'), $balas('Sisa cuti Anda 12 hari.'), $balas('', 'refusal')]));
        $tumpuk->push(Middleware::history($jejak));
        app()->instance('ai.kirim', new Client(['handler' => $tumpuk]));

        $this->sebagai('karyawan')->post('/saya/klaim/baca', ['struk' => UploadedFile::fake()->image('struk.jpg', 40, 40)])->assertOk()->assertExactJson(['tanggal' => '2026-12-20', 'penjual' => 'Toko Contoh', 'jumlah' => 125000]);
        $isi = json_decode((string) $jejak[0]['request']->getBody(), true);
        $this->assertSame('image/jpeg', $isi['messages'][0]['content'][0]['source']['media_type']);
        $this->assertSame('json_schema', $isi['output_config']['format']['type']);
        $this->assertStringContainsString('kunci-uji', json_encode($jejak[0]['request']->getHeaders()));

        $k = $this->orang('Citra');
        $this->post('/saya/asisten', ['tanya' => 'Sisa cuti saya berapa?'])->assertSessionHasNoErrors();
        $this->get('/saya/asisten')->assertSee('Sisa cuti Anda 12 hari.');
        $kirim = (string) $jejak[1]['request']->getBody();
        foreach ([$k->nik_ktp, $k->rekening, $k->npwp] as $rahasia) {
            $rahasia && $this->assertStringNotContainsString((string) $rahasia, $kirim);
        }
        $this->post('/saya/asisten', ['tanya' => 'Sisa cuti saya berapa?'])->assertSessionHasNoErrors();
        $this->assertSame('aplikasi', ObrolanAi::latest('id')->value('sumber')); // AI menolak, dijawab dari data aplikasi
    }

    public function test_whatsapp_email_dan_webhook(): void
    {
        Http::fake(['api.fonnte.com/*' => Http::sequence()->push(['status' => true])->push(['status' => false, 'reason' => 'nomor salah']), 'graph.facebook.com/*' => Http::response(['messages' => [['id' => 'x']]]), 'terima.example.com/*' => Http::response('ok')]);
        $antre = fn (string $s) => PesanKeluar::create(['saluran' => $s, 'tujuan' => $s === 'wa' ? '0800-123' : 'a@contoh.test', 'judul' => 'Uji', 'isi' => 'Halo', 'status' => 'menunggu']);
        PesanKeluar::query()->delete();
        $antre('wa');
        Pemberitahuan::kirimAntrean();
        Http::assertNothingSent();
        Pengaturan::simpan('wa_token', 'token-uji');
        Pengaturan::simpan('wa_aktif', '1');
        $antre('wa');
        $this->assertSame(['terkirim' => 1, 'gagal' => 1], Pemberitahuan::kirimAntrean());
        Http::assertSent(fn ($r) => $r->url() === 'https://api.fonnte.com/send' && $r['target'] === '62800123' && $r->hasHeader('Authorization', 'token-uji'));
        Pengaturan::simpan('wa_penyedia', 'cloud_api');
        Pengaturan::simpan('wa_nomor_id', '999');
        $antre('wa');
        $this->assertSame(1, Pemberitahuan::kirimAntrean()['terkirim']);
        Pengaturan::simpan('email_host', 'smtp.contoh.test');
        Pengaturan::simpan('email_pengguna', 'kirim@contoh.test');
        Pengaturan::simpan('email_sandi', 'x');
        Pengaturan::simpan('email_aktif', '1');
        $antre('email');
        $this->assertSame(1, Pemberitahuan::kirimAntrean()['terkirim']);

        $w = Webhook::create(['nama' => 'Uji', 'alamat' => 'https://terima.example.com/x', 'peristiwa' => ['tiket.baru'], 'aktif' => true, 'rahasia' => 'kunci-webhook']);
        $this->sebagai('karyawan')->post('/saya/tiket', ['kategori' => 'it', 'judul' => 'Laptop', 'isi' => 'Rusak'])->assertSessionHasNoErrors();
        Http::assertSent(fn ($r) => str_contains($r->url(), 'terima.example.com') && $r->hasHeader('X-Hris-Tanda', hash_hmac('sha256', $r->body(), 'kunci-webhook')));
        $this->assertSame('200', $w->refresh()->terakhir_status);
        foreach (['http://contoh.com', 'https://127.0.0.1/x', 'https://10.0.0.5', 'https://169.254.169.254/latest'] as $a) {
            $this->assertFalse(KirimWebhook::alamatAman($a), $a);
        }
    }
}
