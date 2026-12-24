<?php

namespace Tests\Feature;

use App\Http\Controllers\SayaController;
use App\Layanan\BacaStruk;
use App\Models\Cuti;
use App\Models\JenisCuti;
use App\Models\Pengaturan;
use App\Models\User;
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
}
