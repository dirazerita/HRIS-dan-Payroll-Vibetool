<?php

namespace Tests\Feature;

use App\Models\Karyawan;
use App\Models\Perusahaan;
use App\Models\PolaKerja;
use App\Models\SlipGaji;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Tests\TestCase;

/** Pemasangan sungguhan: basis data kosong, tanpa data contoh. */
class PasangTest extends TestCase
{
    use DatabaseMigrations;

    protected bool $seed = false;

    public function test_pasang_lalu_pakai_dari_nol(): void
    {
        config(['app.demo' => false]);
        $this->artisan('hris:pasang', ['--perusahaan' => 'PT Uji Pasang', '--nama' => 'Pemilik Uji', '--email' => 'bukan email'])->assertFailed();
        $this->artisan('hris:pasang', ['--perusahaan' => 'PT Uji Pasang', '--nama' => 'Pemilik Uji', '--email' => 'pemilik@uji.test'])->assertSuccessful();
        $this->artisan('hris:pasang')->expectsOutputToContain('sudah terpasang')->assertSuccessful();
        $this->assertSame([1, 0], [User::count(), Karyawan::count()]);
        $u = User::first();
        $this->actingAs($u)->get('/')->assertRedirect('/akun'); // kata sandi sementara harus diganti
        $u->forceFill(['wajib_ganti_sandi' => false])->save();
        $this->get('/masuk');
        foreach (['/', '/karyawan', '/gaji', '/kehadiran', '/kehadiran/rekap', '/jadwal', '/pajak', '/analitik', '/rekrutmen', '/kinerja', '/talenta', '/papan-tugas', '/suasana', '/bagan', '/pengaturan', '/laporan', '/aturan', '/kalkulator'] as $h) {
            $this->actingAs($u)->get($h)->assertOk();
        }
        $pt = Perusahaan::first();
        $this->post('/m/karyawan', ['nama' => 'Karyawan Satu', 'nik_karyawan' => 'K1', 'perusahaan_id' => $pt->id, 'status_kerja' => 'PKWTT', 'tanggal_masuk' => '2026-01-05', 'jenis_upah' => 'bulanan', 'gaji_pokok' => 6_000_000, 'status_ptkp' => 'TK/0', 'metode_pajak' => 'gross', 'kewarganegaraan' => 'WNI', 'status' => 'aktif', 'ikut_kes' => 1, 'ikut_jht' => 1, 'ikut_jp' => 1, 'ikut_jkk' => 1, 'ikut_jkm' => 1, 'pola_kerja_id' => PolaKerja::value('id')])->assertSessionHasNoErrors();
        $this->post('/gaji', ['jenis' => 'gaji', 'perusahaan_id' => $pt->id, 'mulai' => '2026-12-01', 'selesai' => '2026-12-31', 'tanggal_bayar' => '2026-12-28'])->assertSessionHasNoErrors();
        $this->assertSame(1, SlipGaji::count());
    }
}
