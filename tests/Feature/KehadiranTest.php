<?php

namespace Tests\Feature;

use App\Http\Controllers\KehadiranController;
use App\Models\Absensi;
use App\Models\CatatanAbsen;
use App\Models\Jadwal;
use App\Models\Lokasi;
use App\Models\MesinAbsen;
use App\Models\Pengaturan;
use App\Models\Persetujuan;
use App\Models\Shift;
use App\Models\ShiftTerbuka;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class KehadiranTest extends TestCase
{
    use RefreshDatabase;

    private const FOTO = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==';

    private function ketuk(string $jenis, array $x = [], string $akun = 'karyawan')
    {
        return $this->sebagai($akun)->postJson('/saya/absen', $x + ['jenis' => $jenis, 'foto' => self::FOTO, 'lintang' => -6.2001, 'bujur' => 106.8167, 'akurasi' => 12]);
    }

    public function test_masuk_telat_dan_pulang(): void
    {
        $this->travelTo('2026-12-28 08:25:00');
        $this->ketuk('pulang')->assertStatus(422);
        $this->ketuk('masuk', ['foto' => null])->assertJsonValidationErrors('foto');
        $this->ketuk('masuk', [], 'felix')->assertOk()->assertJson(['telat' => 25]);
        $this->ketuk('masuk')->assertOk()->assertJson(['telat' => 0]); // Citra berjam fleksibel
        $this->ketuk('masuk')->assertStatus(422);
        $this->travelTo('2026-12-28 17:05:00');
        $this->ketuk('pulang')->assertOk();
        $a = Absensi::where('karyawan_id', $this->orang('Citra')->id)->where('tanggal', '2026-12-28')->first();
        $this->assertSame(460, $a->kerja_menit); // 8 jam 40 menit dikurangi istirahat
        $this->sebagai('felix')->get("/berkas/absen/{$a->id}/masuk_foto")->assertStatus(404);
        $this->sebagai('atasan')->get("/berkas/absen/{$a->id}/masuk_foto")->assertOk();
    }

    public function test_di_luar_area_ditandai_atau_ditolak(): void
    {
        $this->travelTo('2026-12-28 07:55:00');
        $this->ketuk('masuk', ['lintang' => -6.3])->assertOk();
        $this->assertContains('di_luar_radius', Absensi::where('karyawan_id', $this->orang('Citra')->id)->where('tanggal', '2026-12-28')->first()->tanda);
        Pengaturan::simpan('absen_lokasi', 'tolak');
        $this->ketuk('masuk', ['lintang' => -6.3], 'felix')->assertStatus(422)->assertJsonValidationErrors('lokasi');
        $this->ketuk('masuk', ['palsu' => true], 'felix')->assertStatus(422);
        $this->ketuk('masuk', ['lintang' => -6.3, 'mode' => 'rumah'], 'felix')->assertOk();
    }

    public function test_cocokkan_wajah(): void
    {
        $this->travelTo('2026-12-28 07:55:00');
        $k = $this->orang('Citra');
        $a = array_fill(0, 128, 0.1);
        $k->update(['sidik_wajah' => $a]);
        $this->assertStringNotContainsString('0.1', (string) DB::table('karyawan')->where('id', $k->id)->value('sidik_wajah'));
        Pengaturan::simpan('absen_wajah', 'tolak');
        $this->get('/wajah-hp')->assertOk();
        $this->ketuk('masuk')->assertStatus(422)->assertJsonValidationErrors('wajah');
        $this->ketuk('masuk', ['sidik' => array_fill(0, 128, -0.1)])->assertStatus(422);
        $this->ketuk('masuk', ['sidik' => $a])->assertOk();
    }

    public function test_absen_luring_tidak_tercatat_dua_kali(): void
    {
        $this->travelTo('2026-12-28 13:00:00');
        $x = ['luring' => true, 'waktu' => '2026-12-28T01:02:00Z', 'kunci_unik' => 'abc-1'];
        $this->ketuk('masuk', $x)->assertOk();
        $this->ketuk('masuk', $x)->assertOk();
        $a = Absensi::where('karyawan_id', $this->orang('Citra')->id)->where('tanggal', '2026-12-28')->first();
        $this->assertSame('08:02', $a->masuk->format('H:i'));
        $this->assertSame(1, CatatanAbsen::where('kunci_unik', 'like', '%abc-1')->count());
        $this->ketuk('masuk', ['luring' => true, 'waktu' => '2026-12-20T01:00:00Z', 'kunci_unik' => 'abc-2'], 'felix')->assertStatus(422);
    }

    public function test_shift_malam_tersimpan_di_tanggal_mulai(): void
    {
        $k = $this->orang('Agus');
        Jadwal::updateOrCreate(['karyawan_id' => $k->id, 'tanggal' => '2026-12-29'], ['shift_id' => Shift::where('kode', 'M')->value('id'), 'libur' => false]);
        $m = MesinAbsen::create(['perusahaan_id' => $k->perusahaan_id, 'lokasi_id' => $k->lokasi_id, 'nama' => 'Gerbang', 'nomor_seri' => 'SN001', 'token' => 'x', 'aktif' => true]);
        $this->travelTo('2026-12-30 08:00:00');
        $log = "{$k->pin_mesin}\t2026-12-29 22:56:10\t0\t1\n{$k->pin_mesin}\t2026-12-30 07:03:44\t1\t1\n999\t2026-12-30 07:00:00\t0\t1\n";
        $kirim = fn () => $this->call('POST', '/iclock/cdata?SN=SN001&table=ATTLOG', [], [], [], ['CONTENT_TYPE' => 'text/plain'], $log);
        $kirim()->assertOk()->assertSee('OK: 2');
        $kirim()->assertOk();
        $a = Absensi::where('karyawan_id', $k->id)->whereIn('tanggal', ['2026-12-29', '2026-12-30'])->get();
        $this->assertCount(1, $a);
        $this->assertSame('2026-12-29', $a[0]->tanggal->toDateString());
        $this->assertSame(['22:56', '07:03', 0], [$a[0]->masuk->format('H:i'), $a[0]->pulang->format('H:i'), $a[0]->telat_menit]);
        $this->call('POST', '/iclock/cdata?SN=ASING&table=ATTLOG', [], [], [], [], $log)->assertForbidden();
        $this->assertNotNull($m->refresh()->terakhir_kontak);
    }

    public function test_qr_kios(): void
    {
        $this->travelTo('2026-12-28 07:58:00');
        $l = Lokasi::where('nama', 'Kantor pusat')->first();
        $langkah = intdiv(now()->timestamp, 30);
        // Kios memakai jam server sesungguhnya; di uji ini langkahnya dihitung dari jam yang sama.
        $jalur = KehadiranController::jalurQr($l);
        $this->sebagai('karyawan')->get($jalur)->assertRedirect('/saya')->assertSessionHas('gagal');
        Pengaturan::simpan('kiosk_aktif', '1');
        $this->sebagai('karyawan')->get($jalur)->assertRedirect('/saya')->assertSessionHas('ok');
        $this->sebagai('felix')->get("/saya/absen-qr/{$l->id}/{$langkah}/salah")->assertSessionHas('gagal');
        $this->get("/kios/{$l->id}")->assertForbidden();
        $this->get(KehadiranController::tautanKios($l))->assertOk();
    }

    public function test_koreksi_absen_setelah_disetujui_mengubah_jam(): void
    {
        $k = $this->orang('Felix');
        $r = $this->sebagai('felix')->post('/saya/ajukan/koreksi_absen', ['tanggal' => '2026-12-23', 'masuk' => '08:00', 'pulang' => '19:30', 'alasan' => 'Lupa absen pulang'])->assertSessionHasNoErrors();
        $p = Persetujuan::where('jenis', 'koreksi_absen')->latest('id')->first();
        $this->sebagai('atasan')->post("/persetujuan/{$p->id}", ['keputusan' => 'setuju'])->assertSessionHasNoErrors();
        $a = Absensi::where('karyawan_id', $k->id)->where('tanggal', '2026-12-23')->first();
        $this->assertSame('19:30', $a->pulang->format('H:i'));
        $this->assertContains('koreksi', $a->tanda);
        $r->assertRedirect();
    }

    public function test_jadwal_dan_shift_terbuka(): void
    {
        $s = ShiftTerbuka::first();
        $k = $this->orang('Joko');
        $this->travelTo($s->tanggal->copy()->subDay());
        Jadwal::where('karyawan_id', $k->id)->where('tanggal', $s->tanggal->toDateString())->delete();
        Jadwal::create(['karyawan_id' => $k->id, 'tanggal' => $s->tanggal->toDateString(), 'libur' => true]);
        $this->sebagai('joko')->post("/saya/shift/{$s->id}/ambil")->assertSessionHasNoErrors();
        $this->assertSame($s->shift_id, Jadwal::where('karyawan_id', $k->id)->where('tanggal', $s->tanggal->toDateString())->value('shift_id'));
        $this->sebagai('joko')->post("/saya/shift/{$s->id}/ambil")->assertSessionHasErrors();
        $this->sebagai('karyawan')->post("/saya/shift/{$s->id}/ambil")->assertNotFound(); // perusahaan lain
    }
}
