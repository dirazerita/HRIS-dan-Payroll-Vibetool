<?php

namespace Tests\Feature;

use App\Dukungan\Totp;
use App\Models\AuditLog;
use App\Models\JenisCuti;
use App\Models\Pengaturan;
use App\Models\Peran;
use App\Models\PeriodeGaji;
use App\Models\SlipGaji;
use App\Models\TokenApi;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class HakAksesTest extends TestCase
{
    use RefreshDatabase;

    public function test_tamu_diminta_masuk(): void
    {
        foreach (['/', '/saya', '/gaji', '/m/karyawan', '/pengaturan', '/berkas/absen/1/masuk_foto', '/saya/slip'] as $u) {
            $this->get($u)->assertRedirect('/masuk');
        }
        $this->getJson('/api/hp/beranda')->assertUnauthorized();
        $this->getJson('/api/v1/karyawan')->assertUnauthorized();
    }

    public function test_karyawan_hanya_melihat_miliknya(): void
    {
        $this->sebagai('karyawan');
        foreach (['/gaji', '/karyawan', '/m/karyawan', '/m/karyawan/ekspor', '/laporan', '/pengaturan', '/audit', '/analitik', '/pelanggaran', '/token'] as $u) {
            $this->assertContains($this->get($u)->getStatusCode(), [302, 403, 404], $u);
        }
        $lain = SlipGaji::where('karyawan_id', $this->orang('Felix')->id)->first();
        $this->get("/saya/slip/{$lain->id}")->assertNotFound();
        $this->get("/saya/slip/{$lain->id}/pdf")->assertNotFound();
        $this->post('/m/karyawan/'.$this->orang('Citra')->id, ['gaji_pokok' => 99_000_000])->assertStatus(403);
    }

    public function test_atasan_hanya_melihat_timnya_dan_tidak_melihat_gaji(): void
    {
        $tim = $this->orang('Citra');
        $luar = $this->orang('Joko');
        $this->sebagai('atasan')->get("/m/karyawan/{$luar->id}")->assertNotFound();
        $this->sebagai('atasan')->get("/karyawan/{$luar->id}")->assertNotFound();
        $h = $this->sebagai('atasan')->get("/karyawan/{$tim->id}")->assertOk()->getContent();
        foreach ([rp($tim->gaji_pokok), $tim->rekening, $tim->nik_ktp, 'Gaji pokok'] as $s) {
            $this->assertStringNotContainsString((string) $s, $h);
        }
        $this->sebagai('atasan')->get('/gaji')->assertForbidden();
        $id = SlipGaji::first();
        $this->sebagai('atasan')->get("/gaji/{$id->periode_gaji_id}/slip/{$id->id}")->assertForbidden();
        $csv = $this->sebagai('atasan')->get('/m/karyawan/ekspor?bentuk=csv');
        if ($csv->getStatusCode() === 200) {
            $this->assertStringNotContainsString((string) $tim->gaji_pokok, $csv->streamedContent());
            $this->assertStringNotContainsString($luar->nama, $csv->streamedContent());
        }
    }

    public function test_akses_dibatasi_ke_satu_perusahaan(): void
    {
        $u = User::where('email', 'hr@contoh.test')->first();
        $kantor = $this->orang('Citra');
        $pabrik = $this->orang('Joko');
        $u->update(['perusahaan_akses' => [$kantor->perusahaan_id]]);
        $this->sebagai('hr')->get("/m/karyawan/{$kantor->id}")->assertOk();
        $this->sebagai('hr')->get("/m/karyawan/{$pabrik->id}")->assertNotFound();
        $p = PeriodeGaji::where('perusahaan_id', $pabrik->perusahaan_id)->first();
        $this->sebagai('hr')->get("/gaji/{$p->id}")->assertNotFound();
        $this->sebagai('hr')->post('/m/penghasilan_lain', ['karyawan_id' => $pabrik->id, 'jenis' => 'bonus', 'nama' => 'x', 'nominal' => 1, 'tanggal' => '2026-12-24', 'status' => 'siap'])->assertSessionHasErrors('karyawan_id');
    }

    public function test_masuk_dibatasi_dan_akun_mati_tidak_bisa_masuk(): void
    {
        $x = ['email' => 'karyawan@contoh.test', 'password' => 'demo12345'];
        $this->post('/masuk', $x)->assertRedirect('/saya');
        $this->post('/keluar');
        User::where('email', $x['email'])->update(['aktif' => false]);
        $this->post('/masuk', $x)->assertSessionHasErrors('email');
        for ($i = 0; $i < 5; $i++) {
            $this->post('/masuk', ['email' => 'hr@contoh.test', 'password' => 'salah']);
        }
        $this->post('/masuk', ['email' => 'hr@contoh.test', 'password' => 'demo12345'])->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->assertGreaterThan(4, AuditLog::where('aksi', 'gagal masuk')->count());
    }

    public function test_verifikasi_dua_langkah(): void
    {
        $u = User::where('email', 'hr@contoh.test')->first();
        $r = Totp::rahasia();
        $u->forceFill(['totp_rahasia' => $r, 'totp_aktif' => true, 'kode_cadangan' => ['AAAA-BBBB']])->save();
        $x = ['email' => 'hr@contoh.test', 'password' => 'demo12345'];
        $this->post('/masuk', $x)->assertRedirect('/masuk/kode');
        $this->assertGuest();
        $this->post('/masuk/kode', ['kode' => '000000'])->assertSessionHasErrors('kode');
        $this->post('/masuk/kode', ['kode' => 'aaaa-bbbb'])->assertRedirect('/');
        $this->assertAuthenticatedAs($u->fresh());
        $this->assertSame([], $u->fresh()->kode_cadangan);
        $this->postJson('/api/hp/masuk', $x)->assertStatus(422)->assertJson(['perlu_kode' => true]);
    }

    public function test_peran_terakhir_dan_diri_sendiri_dijaga(): void
    {
        $p = User::where('email', 'pemilik@contoh.test')->first();
        // HR boleh membuka pengaturan, tetapi tidak bisa memberi hak yang tidak ia miliki.
        $hr = User::where('email', 'hr@contoh.test')->first();
        $x = ['nama' => 'Tamu', 'email' => 'tamu@contoh.test', 'aktif' => 1];
        $this->sebagai('hr')->post('/pengguna', $x + ['peran_id' => $p->peran_id])->assertForbidden();
        $this->sebagai('hr')->post("/pengguna/{$p->id}/reset")->assertForbidden();
        $this->sebagai('hr')->post('/peran', ['nama' => 'Super', 'lingkup' => 'semua', 'izin' => ['gaji_setujui' => 'kelola']])->assertForbidden();
        $this->sebagai('hr')->post("/peran/{$hr->peran_id}", ['nama' => 'HR', 'lingkup' => 'semua', 'izin' => ['pengaturan' => 'kelola', 'gaji_setujui' => 'kelola']])->assertForbidden();
        $this->sebagai('pemilik')->post("/pengguna/{$p->id}", ['nama' => $p->nama, 'email' => $p->email, 'peran_id' => Peran::where('nama', 'Karyawan')->value('id'), 'aktif' => 0]);
        $this->assertTrue($p->fresh()->aktif);
        $this->assertSame('Pemilik', $p->fresh()->peran->nama);
        $this->sebagai('pemilik')->post("/peran/{$p->peran_id}/hapus");
        $this->assertNotNull($p->peran()->first());
    }

    public function test_api_aplikasi_hp(): void
    {
        $t = $this->postJson('/api/hp/masuk', ['email' => 'karyawan@contoh.test', 'password' => 'demo12345', 'perangkat' => 'Uji'])->assertOk()->json('token');
        $this->assertDatabaseMissing('token_api', ['sidik' => $t]);
        $a = ['Authorization' => "Bearer $t"];
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/hp/beranda', $a)->assertOk()->assertJsonStructure(['nama', 'jadwal', 'saldo', 'atur' => ['foto']]);
        $this->getJson('/api/hp/kehadiran?bulan=2026-11', $a)->assertOk()->assertJsonPath('bulan', 'November 2026');
        $f = $this->getJson('/api/hp/formulir/cuti', $a)->assertOk()->json('isian');
        $this->assertContains('jenis_cuti_id', array_column($f, 'nama'));
        $jenis = collect($f)->firstWhere('nama', 'jenis_cuti_id')['pilihan'][0];
        $id = $this->postJson('/api/hp/pengajuan/cuti', ['jenis_cuti_id' => JenisCuti::where('kode', 'TAHUNAN')->value('id'), 'mulai' => '2026-12-29', 'selesai' => '2026-12-29', 'alasan' => 'Uji'], $a)->assertOk()->json('id');
        $this->assertNotEmpty($jenis['label']);
        $this->postJson("/api/hp/pengajuan/cuti/$id/batal", [], $a)->assertOk();
        $s = $this->getJson('/api/hp/slip', $a)->assertOk()->json('daftar');
        $this->assertCount(12, $s); // 11 gaji dan 1 THR, bulan berjalan belum terbit
        $this->getJson("/api/hp/slip/{$s[0]['id']}", $a)->assertOk()->assertJsonPath('bersih', $s[0]['bersih']);
        $lain = SlipGaji::where('karyawan_id', $this->orang('Felix')->id)->value('id');
        $this->getJson("/api/hp/slip/$lain", $a)->assertNotFound();
        $this->getJson('/api/v1/karyawan', $a)->assertStatus(401); // kunci HP bukan kunci integrasi
        $this->postJson('/api/hp/keluar', [], $a)->assertOk();
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/hp/beranda', $a)->assertUnauthorized();
    }

    public function test_api_integrasi_mengikuti_hak_kunci(): void
    {
        $this->sebagai('pemilik')->post('/token', ['nama' => 'Dasbor', 'kemampuan' => ['karyawan:baca', 'kehadiran:tulis'], 'hari' => 30])->assertSessionHasNoErrors();
        $t = collect(session()->all())->flatten()->first(fn ($v) => is_string($v) && str_starts_with($v, 'hris_'));
        $this->assertNotNull($t, 'Kunci harus ditampilkan sekali');
        $this->app['auth']->forgetGuards();
        $a = ['Authorization' => "Bearer $t"];
        $this->getJson('/api/v1/karyawan?per_halaman=5', $a)->assertOk()->assertJsonCount(5, 'data')->assertJsonMissingPath('data.0.gaji_pokok');
        $this->assertContains($this->getJson('/api/v1/gaji?tahun=2026&bulan=11', $a)->getStatusCode(), [401, 403]);
        $this->travelTo('2026-12-28 09:00:00');
        $this->postJson('/api/v1/kehadiran', ['catatan' => [['nik' => $this->orang('Felix')->nik_karyawan, 'waktu' => '2026-12-28 08:00:00', 'jenis' => 'masuk'], ['nik' => 'ENTAH', 'waktu' => '2026-12-28 08:00:00']]], $a)->assertOk()->assertJsonPath('hasil.0.ok', true)->assertJsonPath('hasil.1.ok', false);
        TokenApi::latest('id')->first()->update(['kedaluwarsa' => now()->subDay()]);
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/karyawan', $a)->assertUnauthorized();
    }

    public function test_pesan_keluar_dan_ai_mati_sampai_kunci_diisi(): void
    {
        Http::fake();
        Mail::fake();
        $this->assertFalse(Pengaturan::nyala('email_aktif'));
        $this->artisan('hris:sering')->assertSuccessful();
        $this->artisan('hris:harian')->assertSuccessful();
        $this->sebagai('karyawan')->post('/saya/asisten', ['tanya' => 'Sisa cuti saya berapa?'])->assertSessionHasNoErrors();
        $this->sebagai('karyawan')->get('/saya/asisten')->assertOk()->assertSee('Cuti tahunan', false);
        Http::assertNothingSent();
        Mail::assertNothingSent();
    }
}
