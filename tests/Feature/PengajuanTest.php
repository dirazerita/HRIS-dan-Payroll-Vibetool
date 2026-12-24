<?php

namespace Tests\Feature;

use App\Layanan\AlurPengajuan;
use App\Layanan\PengelolaCuti;
use App\Models\Angsuran;
use App\Models\AuditLog;
use App\Models\Cuti;
use App\Models\Delegasi;
use App\Models\JenisCuti;
use App\Models\JenisKlaim;
use App\Models\Klaim;
use App\Models\Lembur;
use App\Models\Persetujuan;
use App\Models\Pinjaman;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PengajuanTest extends TestCase
{
    use RefreshDatabase;

    private function jenis(string $kode): int
    {
        return JenisCuti::where('kode', $kode)->value('id');
    }

    private function langkah(string $jenis): Persetujuan
    {
        $id = Persetujuan::where('jenis', $jenis)->max('objek_id');

        return AlurPengajuan::langkahAktif($jenis, $id);
    }

    public function test_cuti_dua_langkah_memotong_saldo(): void
    {
        $k = $this->orang('Felix');
        $t = JenisCuti::where('kode', 'TAHUNAN')->first();
        $awal = PengelolaCuti::saldo($k, $t, 2027)['sisa'];
        $this->travelTo('2027-01-04 09:00:00');
        PengelolaCuti::berikanJatah(2027);
        $this->sebagai('felix')->post('/saya/ajukan/cuti', ['jenis_cuti_id' => $t->id, 'mulai' => '2027-02-01', 'selesai' => '2027-02-07', 'alasan' => 'Pulang kampung'])->assertSessionHasNoErrors();
        $c = Cuti::latest('id')->first();
        $this->assertEquals(4, $c->hari); // 5 Februari cuti bersama, 6 dan 7 akhir pekan
        $this->sebagai('hr')->post("/persetujuan/{$this->langkah('cuti')->id}", ['keputusan' => 'setuju'])->assertSessionHasErrors(); // masih di atasan
        $this->sebagai('atasan')->post("/persetujuan/{$this->langkah('cuti')->id}", ['keputusan' => 'setuju'])->assertSessionHasNoErrors();
        $this->assertSame('diajukan', $c->refresh()->status);
        $this->sebagai('hr')->post("/persetujuan/{$this->langkah('cuti')->id}", ['keputusan' => 'setuju'])->assertSessionHasNoErrors();
        $this->assertSame('disetujui', $c->refresh()->status);
        $s = PengelolaCuti::saldo($k, $t, 2027);
        $this->assertEquals(4, $s['terpakai']);
        $this->assertEquals($s['hak'] - 4, $s['sisa'] + $s['menunggu']);
        $this->assertIsNumeric($awal);
    }

    public function test_cuti_yang_tidak_sah_ditolak(): void
    {
        $kirim = fn (array $x, string $akun = 'felix') => $this->sebagai($akun)->post('/saya/ajukan/cuti', $x + ['jenis_cuti_id' => $this->jenis('TAHUNAN'), 'mulai' => '2026-12-28', 'selesai' => '2026-12-28']);
        $kirim(['selesai' => '2026-12-27'])->assertSessionHasErrors('selesai');
        $kirim(['mulai' => '2026-12-26', 'selesai' => '2026-12-27'])->assertSessionHasErrors('mulai'); // akhir pekan
        $kirim(['jenis_cuti_id' => $this->jenis('MELAHIRKAN')])->assertSessionHasErrors('jenis_cuti_id');
        $kirim(['jenis_cuti_id' => $this->jenis('SAKIT')])->assertSessionHasErrors('lampiran');
        $kirim(['jenis_cuti_id' => $this->jenis('MENIKAH'), 'selesai' => '2026-12-31'])->assertSessionHasErrors('selesai');
        $kirim([])->assertSessionHasNoErrors();
        $kirim([])->assertSessionHasErrors('mulai'); // bentrok
        $kirim(['mulai' => '2026-11-02', 'selesai' => '2026-11-30'])->assertSessionHasErrors(); // saldo
    }

    public function test_menolak_wajib_beralasan_dan_tidak_bisa_memutus_milik_sendiri(): void
    {
        $this->sebagai('karyawan')->post('/saya/ajukan/cuti', ['jenis_cuti_id' => $this->jenis('TAHUNAN'), 'mulai' => '2026-12-29', 'selesai' => '2026-12-29'])->assertSessionHasNoErrors();
        $p = $this->langkah('cuti');
        $this->sebagai('atasan')->post("/persetujuan/{$p->id}", ['keputusan' => 'tolak'])->assertSessionHasErrors('catatan');
        $this->sebagai('atasan')->post("/persetujuan/{$p->id}", ['keputusan' => 'tolak', 'catatan' => 'Rilis minggu itu'])->assertSessionHasNoErrors();
        $this->assertSame('ditolak', Cuti::latest('id')->first()->status);
        // Permintaan atasan sendiri jatuh ke pimpinannya, bukan ke dirinya.
        $this->sebagai('atasan')->post('/saya/ajukan/cuti', ['jenis_cuti_id' => $this->jenis('TAHUNAN'), 'mulai' => '2026-12-29', 'selesai' => '2026-12-29'])->assertSessionHasNoErrors();
        $p = $this->langkah('cuti');
        $this->sebagai('atasan')->post("/persetujuan/{$p->id}", ['keputusan' => 'setuju'])->assertSessionHasErrors();
        $this->sebagai('pemilik')->post("/persetujuan/{$p->id}", ['keputusan' => 'setuju'])->assertSessionHasNoErrors();
    }

    public function test_delegasi_menggantikan_atasan(): void
    {
        $p = Persetujuan::where('jenis', 'cuti')->where('penyetuju_id', $this->orang('Andika')->id)->where('status', 'menunggu')->firstOrFail();
        $this->sebagai('surya')->post("/persetujuan/{$p->id}", ['keputusan' => 'setuju'])->assertSessionHasErrors();
        Delegasi::create(['dari_id' => $this->orang('Andika')->id, 'ke_id' => $this->orang('Surya')->id, 'mulai' => '2026-12-20', 'selesai' => '2026-12-31']);
        $this->sebagai('surya')->get('/persetujuan')->assertOk()->assertSee('Cuti tahunan');
        $this->sebagai('surya')->post("/persetujuan/{$p->id}", ['keputusan' => 'setuju'])->assertSessionHasNoErrors();
        $this->assertSame('disetujui', $p->refresh()->status);
    }

    public function test_persetujuan_naik_sendiri_bila_didiamkan(): void
    {
        $p = Persetujuan::where('jenis', 'cuti')->whereNotNull('penyetuju_id')->where('status', 'menunggu')->firstOrFail();
        $this->travelTo(now()->addHours(49));
        $this->artisan('hris:sering')->assertSuccessful();
        $this->assertSame('dilewati', $p->refresh()->status);
        $this->assertNotNull(AlurPengajuan::langkahAktif('cuti', $p->objek_id)->peran_id);
    }

    public function test_klaim_bertingkat_plafon_dan_struk_ganda(): void
    {
        Storage::fake('local');
        $j = JenisKlaim::where('nama', 'Transportasi')->value('id');
        $struk = fn () => UploadedFile::fake()->createWithContent('struk.pdf', '%PDF-1.4 struk yang sama');
        $x = ['jenis_klaim_id' => $j, 'tanggal' => '2026-12-22', 'jumlah' => 600_000, 'penjual' => 'Taksi', 'nomor_struk' => 'A-77'];
        $this->sebagai('felix')->post('/saya/ajukan/klaim', ['jumlah' => 1_200_000, 'struk' => $struk()] + $x)->assertSessionHasErrors('jumlah');
        $this->sebagai('felix')->post('/saya/ajukan/klaim', ['struk' => $struk()] + $x)->assertSessionHasNoErrors();
        $k = Klaim::latest('id')->first();
        $this->assertSame(2, Persetujuan::where('jenis', 'klaim')->where('objek_id', $k->id)->count());
        $this->sebagai('karyawan')->post('/saya/ajukan/klaim', ['struk' => $struk(), 'jumlah' => 90_000] + $x)->assertSessionHasNoErrors();
        $ganda = Klaim::latest('id')->first();
        $this->assertNotEmpty($ganda->tanda);
        $this->assertSame(1, Persetujuan::where('jenis', 'klaim')->where('objek_id', $ganda->id)->count());
        $this->sebagai('karyawan')->get("/berkas/klaim/{$k->id}/struk")->assertNotFound();
        $this->sebagai('felix')->get("/berkas/klaim/{$k->id}/struk")->assertOk();
    }

    public function test_lembur_mematuhi_batas(): void
    {
        $x = ['tanggal' => '2026-12-28', 'mulai' => '17:00', 'selesai' => '22:00', 'kompensasi' => 'uang', 'alasan' => 'Rilis', 'persetujuan_karyawan' => 1];
        $this->sebagai('karyawan')->post('/saya/ajukan/lembur', $x)->assertSessionHasErrors('selesai');
        $this->sebagai('karyawan')->post('/saya/ajukan/lembur', ['persetujuan_karyawan' => 0, 'selesai' => '19:00'] + $x)->assertSessionHasErrors('persetujuan_karyawan');
        $this->sebagai('karyawan')->post('/saya/ajukan/lembur', ['selesai' => '20:00', 'kompensasi' => 'cuti'] + $x)->assertSessionHasNoErrors();
        $this->sebagai('atasan')->post("/persetujuan/{$this->langkah('lembur')->id}", ['keputusan' => 'setuju'])->assertSessionHasNoErrors();
        $this->assertEquals(3, Lembur::latest('id')->first()->jam);
        $this->assertGreaterThan(0, PengelolaCuti::saldo($this->orang('Citra'), JenisCuti::where('kode', 'PENGGANTI')->first())['hak']);
    }

    public function test_pinjaman_gaji_di_muka_dan_data_diri(): void
    {
        $this->sebagai('karyawan')->post('/saya/ajukan/pinjaman', ['jenis' => 'kasbon', 'jumlah' => 2_000_000, 'tenor' => 3, 'mulai_potong' => '2027-01-28', 'alasan' => 'Sewa'])->assertSessionHasNoErrors();
        foreach (['atasan', 'hr', 'keuangan'] as $a) {
            $this->sebagai($a)->post("/persetujuan/{$this->langkah('pinjaman')->id}", ['keputusan' => 'setuju'])->assertSessionHasNoErrors();
        }
        $p = Pinjaman::latest('id')->first();
        $this->assertSame(['berjalan', 3, 2_000_000], [$p->status, Angsuran::where('pinjaman_id', $p->id)->count(), (int) Angsuran::where('pinjaman_id', $p->id)->sum('jumlah')]);

        $this->sebagai('karyawan')->post('/saya/ajukan/gaji_di_muka', ['jumlah' => 90_000_000])->assertSessionHasErrors('jumlah');
        $this->sebagai('karyawan')->post('/saya/ajukan/gaji_di_muka', ['jumlah' => 1_000_000, 'alasan' => 'Keperluan'])->assertSessionHasNoErrors();

        $this->sebagai('karyawan')->post('/saya/profil', ['telepon' => '0800111222', 'rekening' => '0009998887', 'gaji_pokok' => 99_000_000])->assertSessionHasNoErrors();
        $this->assertNotSame('0800111222', $this->orang('Citra')->telepon);
        $mentah = DB::table('perubahan_data')->latest('id')->value('perubahan');
        $this->assertStringNotContainsString('0009998887', $mentah);
        $this->sebagai('hr')->post("/persetujuan/{$this->langkah('perubahan_data')->id}", ['keputusan' => 'setuju'])->assertSessionHasNoErrors();
        $k = $this->orang('Citra');
        $this->assertSame(['0800111222', '0009998887', 14_000_000], [$k->telepon, $k->rekening, $k->gaji_pokok]);
        $this->assertStringNotContainsString('0009998887', (string) DB::table('karyawan')->where('id', $k->id)->value('rekening'));
        $this->assertSame(0, AuditLog::where('sesudah', 'like', '%0009998887%')->count());
    }

    public function test_tukar_shift_perlu_rekan_dan_batal(): void
    {
        $this->sebagai('karyawan')->post('/saya/ajukan/tukar_shift', ['dengan_id' => $this->orang('Felix')->id, 'tanggal' => '2026-12-28', 'tanggal_ganti' => '2026-12-29', 'alasan' => 'Janji dokter'])->assertSessionHasNoErrors();
        $p = $this->langkah('tukar_shift');
        $this->sebagai('atasan')->post("/persetujuan/{$p->id}", ['keputusan' => 'setuju'])->assertSessionHasErrors('keputusan');
        $this->sebagai('felix')->post("/saya/tukar/{$p->objek_id}", ['jawab' => 'ya'])->assertSessionHas('ok');
        $this->sebagai('atasan')->post("/persetujuan/{$p->id}", ['keputusan' => 'setuju'])->assertSessionHasNoErrors();
        $c = Cuti::where('karyawan_id', $this->orang('Citra')->id)->where('status', 'diajukan')->first();
        $this->sebagai('felix')->post("/saya/pengajuan/cuti/{$c->id}/batal")->assertNotFound();
        $this->sebagai('karyawan')->post("/saya/pengajuan/cuti/{$c->id}/batal")->assertSessionHas('ok');
        $this->assertSame('dibatalkan', $c->refresh()->status);
    }
}
