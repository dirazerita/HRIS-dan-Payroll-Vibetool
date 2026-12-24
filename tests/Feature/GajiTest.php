<?php

namespace Tests\Feature;

use App\Layanan\EksporGaji;
use App\Models\BuktiPotong;
use App\Models\Jadwal;
use App\Models\Karyawan;
use App\Models\Pengaturan;
use App\Models\PenghasilanLain;
use App\Models\PeriodeGaji;
use App\Models\Pinjaman;
use App\Models\Regulasi;
use App\Models\RiwayatKarier;
use App\Models\Shift;
use App\Models\SiklusMerit;
use App\Models\SlipGaji;
use App\Models\User;
use App\Models\UsulanMerit;
use App\Penggajian\MesinGaji;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GajiTest extends TestCase
{
    use RefreshDatabase;

    private function desember(string $nama = 'kantor'): PeriodeGaji
    {
        return PeriodeGaji::where('nama', "Gaji Desember 2026 $nama")->firstOrFail();
    }

    /** PPh 21 setahun dihitung ulang di sini dengan cara lain, langsung dari Pasal 17. */
    public function test_pajak_setahun_sama_dengan_hitungan_pasal_17(): void
    {
        $ptkp = ['TK/0' => 54, 'TK/1' => 58.5, 'K/0' => 58.5, 'K/1' => 63, 'K/2' => 67.5, 'K/3' => 72];
        $n = 0;
        foreach (Karyawan::with('slipGaji.periodeGaji')->whereIn('status_kerja', ['PKWTT', 'PKWT'])->where('tanggal_masuk', '<', '2026-01-01')->get() as $k) {
            $s = $k->slipGaji;
            $bruto = $s->sum('bruto_pajak');
            $this->assertCount(12, $s->filter(fn ($x) => $x->periodeGaji->jenis === 'gaji'), $k->nama);
            $neto = $bruto - min(6_000_000, $bruto * .05) - $s->sum('iuran_pensiun');
            $pkp = floor(max(0, $neto - $ptkp[$k->status_ptkp] * 1e6) / 1000) * 1000;
            $pajak = 0;
            foreach ([[60e6, .05], [190e6, .15], [250e6, .25], [4500e6, .30]] as [$lapis, $tarif]) {
                $kena = min($pkp, $lapis);
                $pajak += $kena * $tarif;
                $pkp -= $kena;
            }
            $this->assertEqualsWithDelta($pajak, $s->sum('pph'), $k->metode_pajak === 'gross' ? ($k->dtp ? 1e9 : 2) : 60, "PPh 21 setahun {$k->nama}");
            $n++;
        }
        $this->assertGreaterThan(15, $n);
    }

    public function test_slip_berimbang_dan_jurnal_seimbang(): void
    {
        foreach (SlipGaji::with('slipRincian')->get() as $s) {
            $r = $s->slipRincian;
            $this->assertSame($s->bersih, (int) ($r->where('jenis', 'pendapatan')->sum('nominal') - $r->where('jenis', 'potongan')->sum('nominal')));
            $this->assertSame($s->bersih, $s->pendapatan - $s->potongan);
        }
        foreach (PeriodeGaji::where('status', 'dibayar')->get() as $p) {
            $j = EksporGaji::jurnal($p);
            $debit = array_sum(array_column($j, 'debit'));
            $this->assertSame($debit, array_sum(array_column($j, 'kredit')), $p->nama);
            $this->assertGreaterThan(0, $debit);
        }
    }

    public function test_thr_setahun_penuh_dan_prorata(): void
    {
        $thr = fn (string $n) => $this->orang($n)->slipGaji()->whereHas('periodeGaji', fn ($q) => $q->where('jenis', 'thr'))->with('slipRincian')->get();
        // Pokok 14 juta dan tunjangan komunikasi 200 ribu yang masuk dasar THR.
        $this->assertSame(14_200_000, $thr('Citra')->first()->slipRincian->firstWhere('kode', 'THR')->nominal);
        // Nurul masuk 6 Oktober 2025, lima bulan penuh pada 21 Maret 2026.
        $this->assertSame((int) round(8_200_000 * 5 / 12), $thr('Nurul')->first()->slipRincian->firstWhere('kode', 'THR')->nominal);
        $this->assertCount(0, $thr('Rizky'));
        $this->assertCount(1, $thr('Yohana'));
    }

    public function test_alur_ajukan_setujui_dan_mode_contoh_tidak_bisa_membayar(): void
    {
        $p = $this->desember();
        $this->sebagai('hr')->post("/gaji/{$p->id}/ajukan")->assertSessionHas('ok');
        $this->sebagai('hr')->post("/gaji/{$p->id}/setujui")->assertForbidden();
        $this->sebagai('hr')->post("/gaji/{$p->id}/hitung")->assertSessionHasErrors('status');
        $this->sebagai('keuangan')->post("/gaji/{$p->id}/setujui")->assertSessionHas('ok');
        $this->sebagai('keuangan')->post("/gaji/{$p->id}/dibayar", ['bukti_bayar' => 'TRX-1'])->assertSessionHasErrors('status');
        $this->assertSame('disetujui', $p->refresh()->status);

        config(['app.demo' => false]);
        $slip = $p->slipGaji()->where('karyawan_id', $this->orang('Citra')->id)->first();
        $this->sebagai('karyawan')->get("/saya/slip/{$slip->id}")->assertNotFound();
        $this->sebagai('keuangan')->post("/gaji/{$p->id}/dibayar", ['bukti_bayar' => ''])->assertSessionHasErrors('bukti_bayar');
        $this->sebagai('keuangan')->post("/gaji/{$p->id}/dibayar", ['bukti_bayar' => 'TRX-1'])->assertSessionHas('ok');
        $this->assertSame('dibayar', $p->refresh()->status);
        $this->sebagai('karyawan')->get("/saya/slip/{$slip->id}")->assertOk()->assertSee(rp($slip->bersih));
        $this->sebagai('keuangan')->post("/gaji/{$p->id}/kembalikan")->assertSessionHasErrors('status');
    }

    public function test_pemilik_yang_mengajukan_tidak_boleh_menyetujui_sendiri(): void
    {
        $p = $this->desember();
        $this->sebagai('pemilik')->post("/gaji/{$p->id}/ajukan")->assertSessionHas('ok');
        $this->sebagai('pemilik')->post("/gaji/{$p->id}/setujui")->assertSessionHasErrors('status');
        Pengaturan::simpan('gaji_dua_orang', '0');
        $this->sebagai('pemilik')->post("/gaji/{$p->id}/setujui")->assertSessionHas('ok');
    }

    public function test_angsuran_dipotong_lalu_kembali_saat_persetujuan_dibuka(): void
    {
        $x = Pinjaman::where('karyawan_id', $this->orang('Joko')->id)->firstOrFail();
        $this->assertSame(2_000_000, $x->sisa); // Oktober dan November sudah dipotong
        $p = $this->desember('pabrik');
        $this->sebagai('hr')->post("/gaji/{$p->id}/ajukan");
        $this->sebagai('keuangan')->post("/gaji/{$p->id}/setujui")->assertSessionHas('ok');
        $this->assertSame(1_500_000, $x->refresh()->sisa);
        $this->sebagai('keuangan')->post("/gaji/{$p->id}/kembalikan")->assertSessionHas('ok');
        $this->assertSame(2_000_000, $x->refresh()->sisa);
    }

    public function test_pph_ditanggung_pemerintah_tidak_mengurangi_gaji_bersih(): void
    {
        $s = $this->orang('Wati')->slipGaji()->with('slipRincian')->where('pph_dtp', '>', 0)->first();
        $this->assertNotNull($s);
        $this->assertSame($s->pph, $s->pph_dtp);
        $this->assertSame($s->slipRincian->firstWhere('kode', 'PPH21')->nominal, $s->slipRincian->firstWhere('kode', 'PPH_DTP')->nominal);
        $this->assertSame(0, (int) $this->orang('Citra')->slipGaji()->sum('pph_dtp'));
    }

    public function test_gaji_ditanggung_perusahaan_utuh_setelah_pajak(): void
    {
        $s = $this->orang('Ratna')->slipGaji()->with('slipRincian')->whereHas('periodeGaji', fn ($q) => $q->where('jenis', 'gaji')->where('bulan', 5))->first();
        $this->assertGreaterThan(0, $s->tunjangan_pajak);
        $this->assertSame($s->tunjangan_pajak, $s->pph);
        $this->assertSame(45_000_000 + 6_800_000 + 500_000 - $s->slipRincian->whereIn('kode', ['BPJS_KES', 'BPJS_JHT', 'BPJS_JP'])->sum('nominal'), $s->bersih);
    }

    public function test_periode_baru_tidak_boleh_menindih_dan_simulasi_tidak_bisa_diajukan(): void
    {
        $isi = ['jenis' => 'gaji', 'perusahaan_id' => $this->desember()->perusahaan_id, 'mulai' => '2026-12-01', 'selesai' => '2026-12-31', 'tanggal_bayar' => '2026-12-28'];
        $this->sebagai('hr')->post('/gaji', $isi)->assertSessionHasErrors('mulai');
        $this->sebagai('hr')->post('/gaji', $isi + ['simulasi' => 1])->assertSessionHas('ok');
        $p = PeriodeGaji::latest('id')->first();
        $this->sebagai('hr')->post("/gaji/{$p->id}/ajukan")->assertSessionHasErrors('status');
        $this->sebagai('hr')->get("/gaji/{$p->id}")->assertOk()->assertSee('simulasi');
    }

    public function test_kenaikan_gaji_mundur_menjadi_rapel(): void
    {
        $k = $this->orang('Felix');
        $this->sebagai('hr')->post('/m/riwayat_karier', ['karyawan_id' => $k->id, 'jenis' => 'kenaikan_gaji', 'berlaku' => '2026-10-01', 'gaji_baru' => 13_000_000, 'alasan' => 'Terlambat dicatat'])->assertSessionHasNoErrors();
        $this->assertSame(13_000_000, $k->refresh()->gaji_pokok);
        $this->assertSame(1_000_000, PenghasilanLain::where('karyawan_id', $k->id)->where('jenis', 'rapel')->sum('nominal') + 0); // Oktober dan November
        $this->assertTrue(RiwayatKarier::where('karyawan_id', $k->id)->first()->diterapkan);
    }

    public function test_tunjangan_shift_malam_dan_potongan_alpa(): void
    {
        $k = $this->orang('Agus');
        $s = $k->slipGaji()->with('slipRincian')->whereHas('periodeGaji', fn ($q) => $q->where('jenis', 'gaji')->where('bulan', 11))->first();
        $this->assertEquals(1, $s->hari_alpa);
        $this->assertGreaterThan(0, $s->slipRincian->firstWhere('kode', 'ALPA')->nominal);
        Jadwal::create(['karyawan_id' => $k->id, 'tanggal' => '2026-12-22', 'shift_id' => Shift::where('kode', 'M')->value('id'), 'terbit' => true]);
        (new MesinGaji($p = $this->desember('pabrik')))->hitung();
        $this->assertSame(35_000, $p->slipGaji()->where('karyawan_id', $k->id)->first()->slipRincian->firstWhere('kode', 'TUNJ_SHIFT')->nominal);
    }

    public function test_berkas_ekspor_dan_bukti_potong(): void
    {
        $p = PeriodeGaji::where('nama', 'Gaji November 2026 kantor')->first();
        foreach (['bank', 'bank-csv', 'bpjs', 'jurnal', 'rekap'] as $j) {
            $r = $this->sebagai('hr')->get("/gaji/{$p->id}/unduh/$j");
            $r->assertOk();
            $this->assertNotSame('', $r->streamedContent(), $j);
        }
        $this->sebagai('hr')->get("/gaji/{$this->desember()->id}/unduh/bank")->assertRedirect();
        foreach (['bpmp', 'xml', 'bpa1'] as $j) {
            $this->sebagai('hr')->get("/pajak/unduh/$j?perusahaan_id={$p->perusahaan_id}&tahun=2026&bulan=11")->assertOk();
        }
        $d = $this->desember();
        $this->sebagai('hr')->post("/gaji/{$d->id}/ajukan");
        $this->sebagai('keuangan')->post("/gaji/{$d->id}/setujui");
        $this->sebagai('hr')->post('/pajak/bukti', ['perusahaan_id' => $d->perusahaan_id, 'tahun' => 2026])->assertSessionHas('ok');
        $b = BuktiPotong::where('karyawan_id', $this->orang('Citra')->id)->firstOrFail();
        $this->assertSame($b->rincian['pph_terutang'], (int) $this->orang('Citra')->slipGaji()->sum('pph'));
        $this->assertStringStartsWith('%PDF', $this->sebagai('karyawan')->get("/bukti-potong/{$b->id}")->assertOk()->getContent());
        $lain = BuktiPotong::where('karyawan_id', $this->orang('Felix')->id)->firstOrFail();
        $this->sebagai('karyawan')->get("/bukti-potong/{$lain->id}")->assertStatus(404);
    }

    public function test_pdf_slip_terkunci_sandi(): void
    {
        $s = SlipGaji::where('karyawan_id', $this->orang('Citra')->id)->whereHas('periodeGaji', fn ($q) => $q->where('status', 'dibayar'))->first();
        $isi = $this->sebagai('karyawan')->get("/saya/slip/{$s->id}/pdf")->assertOk()->getContent();
        $this->assertStringStartsWith('%PDF', $isi);
        $this->assertStringContainsString('/Encrypt', $isi);
    }

    public function test_aturan_baru_hanya_berlaku_sejak_tanggalnya(): void
    {
        $a = Regulasi::where('kode', 'ptkp')->latest('berlaku')->first();
        $n = $a->nilai;
        $n['diri'] = 60_000_000;
        $this->sebagai('hr')->post("/aturan/{$a->id}", ['berlaku' => '2027-01-01', 'sumber' => 'Contoh aturan baru', 'n' => array_map('strval', $n)])->assertSessionHasNoErrors();
        \App\Penggajian\Regulasi::segarkan();
        $this->assertSame(54_000_000, \App\Penggajian\Regulasi::pada('2026-12-31')->ambil('ptkp', 'diri'));
        $this->assertSame(60_000_000, \App\Penggajian\Regulasi::pada('2027-01-31')->ambil('ptkp', 'diri'));
        $this->sebagai('hr')->post("/aturan/{$a->id}", ['berlaku' => '2027-02-01', 'sumber' => 'x', 'n' => ['diri' => 'enam puluh'] + $n])->assertSessionHasErrors('nilai');
    }

    public function test_kalkulator_dan_kenaikan_massal(): void
    {
        $this->sebagai('hr')->get('/kalkulator?jenis=gaji&tanggal=2026-12-24&pokok=10000000&tetap=0&ptkp=TK/0&metode=gross')->assertOk()->assertSee('Gaji diterima per bulan');
        $this->sebagai('hr')->get('/kalkulator?jenis=thr&tanggal=2026-12-24&pokok=6000000&tetap=0&bulan=6')->assertOk()->assertSee('Rp3.000.000');
        $this->sebagai('hr')->get('/kalkulator?jenis=lembur&tanggal=2026-12-24&pokok=5190000&tetap=0&jam=2&hari=hari_kerja')->assertOk()->assertSee('Rp105.000');
        $this->sebagai('hr')->post('/merit', ['nama' => 'Kenaikan 2027', 'berlaku' => '2027-01-01', 'anggaran' => 20_000_000, 'm' => [10, 7, 5, 2, 0]])->assertSessionHasNoErrors();
        $s = SiklusMerit::firstOrFail();
        $u = UsulanMerit::where('karyawan_id', $this->orang('Citra')->id)->firstOrFail();
        $this->sebagai('hr')->post("/merit/{$s->id}", ['aksi' => 'terapkan', 'persen' => [$u->id => 5]])->assertForbidden();
        $this->sebagai('pemilik')->post("/merit/{$s->id}", ['aksi' => 'terapkan', 'persen' => [$u->id => 5]])->assertSessionHas('ok');
        $this->assertSame(14_000_000, $this->orang('Citra')->gaji_pokok); // belum berlaku
        $this->travelTo('2027-01-02 08:00:00');
        $this->artisan('hris:harian')->assertSuccessful();
        $this->assertSame(14_700_000, $this->orang('Citra')->gaji_pokok);
        $this->assertNotNull(User::first());
    }
}
