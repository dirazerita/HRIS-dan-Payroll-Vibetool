<?php

namespace Tests\Feature;

use App\Layanan\LaporanSiap;
use App\Models\HasilTes;
use App\Models\Karyawan;
use App\Models\KemajuanKursus;
use App\Models\Kursus;
use App\Models\Lamaran;
use App\Models\LaporanPelanggaran;
use App\Models\Lowongan;
use App\Models\Materi;
use App\Models\Pelamar;
use App\Models\Penawaran;
use App\Models\PenyelesaianAkhir;
use App\Models\Ruang;
use App\Models\Surat;
use App\Models\Survei;
use App\Models\TemplatSurat;
use App\Models\Tes;
use App\Models\Tiket;
use App\Models\User;
use App\Penggajian\Regulasi;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class LayananTest extends TestCase
{
    use RefreshDatabase;

    public function test_dari_lamaran_sampai_jadi_karyawan(): void
    {
        Storage::fake('local');
        $l = Lowongan::where('status', 'tayang')->first();
        $x = ['nama' => 'Tokoh Pelamar', 'email' => 'Tokoh@Contoh.test', 'telepon' => '0800', 'pendidikan' => 'S1 Informatika', 'pengalaman_tahun' => 3, 'keahlian' => 'PHP, Laravel', 'cv' => UploadedFile::fake()->createWithContent('cv.pdf', '%PDF-1.4 cv'), 'setuju' => 1];
        $this->get("/karier/{$l->slug}")->assertOk()->assertSeeText('Dibuat Oleh : Harindra Darmawan. Powered By Vibetool.Id');
        $this->post("/karier/{$l->slug}", ['setuju' => 0] + $x)->assertSessionHasErrors('setuju');
        $this->post("/karier/{$l->slug}", $x + ['situs_web' => 'http://robot'])->assertRedirect('/karier');
        $this->assertSame(0, Pelamar::where('email', 'tokoh@contoh.test')->count());
        $this->post("/karier/{$l->slug}", $x)->assertSessionHasNoErrors();
        $m = Lamaran::latest('id')->first();
        $this->get("/lamaran/{$m->token}")->assertOk();
        $this->post("/karier/{$l->slug}", $x)->assertSessionHasErrors('email');

        $this->sebagai('hr')->post("/rekrutmen/{$m->id}/tes", ['tes_id' => Tes::first()->id])->assertSessionHas('ok');
        $h = HasilTes::where('lamaran_id', $m->id)->first();
        $this->get("/tes/{$h->token}")->assertOk();
        $this->post("/tes/{$h->token}")->assertRedirect();
        $this->get("/tes/{$h->token}")->assertOk()->assertDontSee('kunci');
        $kunci = array_map(fn ($s) => (int) $s['kunci'], Tes::first()->soal);
        $this->post("/tes/{$h->token}", ['j' => $kunci])->assertRedirect();
        $this->assertEquals(100, $h->refresh()->nilai);
        $this->post("/tes/{$h->token}", ['j' => $kunci])->assertStatus(422);

        $w = ['waktu' => '2026-12-30 13:00', 'durasi_menit' => 60, 'cara' => 'video', 'pewawancara_id' => $this->orang('Andika')->id];
        $this->sebagai('hr')->post("/rekrutmen/{$m->id}/wawancara", $w)->assertSessionHasNoErrors();
        $this->sebagai('hr')->post("/rekrutmen/{$m->id}/wawancara", ['waktu' => '2026-12-30 13:30'] + $w)->assertSessionHasErrors('waktu');
        $this->sebagai('hr')->post("/rekrutmen/{$m->id}/penawaran", ['gaji_pokok' => 9_000_000, 'mulai_kerja' => '2027-01-04', 'berlaku_sampai' => '2026-12-31', 'status_kerja' => 'PKWT'])->assertSessionHasNoErrors();
        $p = Penawaran::latest('id')->first();
        $this->get("/penawaran/{$p->token}")->assertOk();
        $this->post("/penawaran/{$p->token}", ['jawab' => 'terima'])->assertSessionHasErrors('nama_ttd');
        $this->post("/penawaran/{$p->token}", ['jawab' => 'terima', 'nama_ttd' => 'Tokoh Pelamar'])->assertSessionHas('ok');
        $this->post("/penawaran/{$p->token}", ['jawab' => 'tolak'])->assertStatus(422);
        $this->sebagai('hr')->post("/rekrutmen/{$m->id}/terima", ['nik_karyawan' => 'BARU-1', 'tanggal_masuk' => '2027-01-04'])->assertSessionHasNoErrors();
        $k = Karyawan::where('nik_karyawan', 'BARU-1')->first();
        $this->assertSame([9_000_000, 'PKWT'], [$k->gaji_pokok, $k->status_kerja]);
    }

    public function test_pelamar_bisa_menghapus_datanya(): void
    {
        $m = Lamaran::whereNull('karyawan_id')->whereNotNull('token')->first();
        $this->post("/lamaran/{$m->token}/hapus")->assertRedirect('/karier');
        $this->assertNull(Pelamar::find($m->pelamar_id));
        $this->assertNull(Lamaran::find($m->id));
    }

    public function test_laporan_anonim_tidak_menyimpan_pelapor(): void
    {
        $this->sebagai('karyawan')->post('/lapor', ['kategori' => 'kecurangan', 'isi' => 'Cerita rahasia yang cukup panjang untuk dikirim.'])->assertSessionHasNoErrors();
        $l = LaporanPelanggaran::latest('id')->first();
        $u = auth()->id();
        $baris = (array) DB::table('laporan_pelanggaran')->where('id', $l->id)->first();
        $this->assertStringNotContainsString('Cerita rahasia', json_encode($baris));
        $this->assertSame(0, DB::table('audit_log')->where('user_id', $u)->where('tabel', 'laporan_pelanggaran')->count());
        $this->post('/lapor/pantau', ['kode' => $l->kode, 'sandi' => 'salah'])->assertSessionHasErrors();
        $this->sebagai('hr')->get("/pelanggaran/{$l->id}")->assertForbidden();
        $this->sebagai('pemilik')->get("/pelanggaran/{$l->id}")->assertOk()->assertSee('Cerita rahasia');
    }

    public function test_survei_anonim_dan_batas_jumlah_jawaban(): void
    {
        $s = Survei::where('status', 'dibuka')->where('anonim', true)->first();
        $this->assertNotNull($s);
        $sebelum = DB::table('jawaban_survei')->where('survei_id', $s->id)->count();
        $k = $this->orang('Lestari');
        DB::table('ikut_survei')->where('survei_id', $s->id)->where('karyawan_id', $k->id)->delete();
        $j = [];
        foreach ($s->pertanyaan as $i => $t) {
            $j[$i] = in_array($t['jenis'], ['skala', 'nps'], true) ? 4 : 'Baik';
        }
        $this->sebagai('lestari')->post("/saya/survei/{$s->id}", ['j' => $j])->assertSessionHasNoErrors();
        $this->assertSame($sebelum + 1, DB::table('jawaban_survei')->where('survei_id', $s->id)->count());
        $this->assertNull(DB::table('jawaban_survei')->where('survei_id', $s->id)->latest('id')->first()->karyawan_id ?? null);
        $this->sebagai('lestari')->post("/saya/survei/{$s->id}", ['j' => $j]);
        $this->assertSame($sebelum + 1, DB::table('jawaban_survei')->where('survei_id', $s->id)->count());
    }

    public function test_tiket_catatan_internal_tidak_terlihat_karyawan(): void
    {
        $this->sebagai('karyawan')->post('/saya/tiket', ['kategori' => 'gaji', 'judul' => 'Slip belum ada', 'isi' => 'Tolong dicek'])->assertSessionHasNoErrors();
        $t = Tiket::latest('id')->first();
        $this->sebagai('hr')->post("/tiket/{$t->id}", ['isi' => 'Cek dulu ke keuangan RAHASIA', 'internal' => 1, 'status' => 'dikerjakan', 'prioritas' => 'tinggi'])->assertSessionHasNoErrors();
        $this->sebagai('hr')->post("/tiket/{$t->id}", ['isi' => 'Sedang kami proses', 'status' => 'dikerjakan', 'prioritas' => 'tinggi'])->assertSessionHasNoErrors();
        $this->sebagai('karyawan')->get("/saya/tiket/{$t->id}")->assertOk()->assertSee('Sedang kami proses')->assertDontSee('RAHASIA');
        $this->sebagai('felix')->get("/saya/tiket/{$t->id}")->assertNotFound();
    }

    public function test_kursus_kuis_dan_sertifikat(): void
    {
        $c = Kursus::where('status', 'terbit')->whereNotNull('soal')->first();
        $k = $this->orang('Lestari');
        KemajuanKursus::where('kursus_id', $c->id)->where('karyawan_id', $k->id)->delete();
        $kunci = array_map(fn ($s) => (int) $s['kunci'], $c->soal);
        $this->sebagai('lestari')->get("/saya/kursus/{$c->id}/sertifikat")->assertNotFound();
        foreach (Materi::where('kursus_id', $c->id)->orderBy('urutan')->get() as $m) {
            $this->sebagai('lestari')->post("/saya/kursus/{$c->id}/materi/{$m->id}")->assertSessionHasNoErrors();
        }
        $this->sebagai('lestari')->post("/saya/kursus/{$c->id}/kuis", ['j' => $kunci])->assertSessionHasNoErrors();
        $this->assertNotNull(KemajuanKursus::where('kursus_id', $c->id)->where('karyawan_id', $k->id)->value('lulus_pada'));
        $this->assertStringStartsWith('%PDF', $this->sebagai('lestari')->get("/saya/kursus/{$c->id}/sertifikat")->assertOk()->getContent());
    }

    public function test_surat_terbit_ditandatangani_dan_bisa_diperiksa(): void
    {
        $k = $this->orang('Felix');
        $this->sebagai('hr')->post('/surat', ['templat_surat_id' => TemplatSurat::first()->id, 'karyawan_id' => $k->id, 'tanggal' => '2026-12-24'])->assertSessionHasNoErrors();
        $s = Surat::latest('id')->first();
        $this->assertStringContainsString($k->nama, $s->isi);
        $this->sebagai('felix')->get("/saya/surat/{$s->id}")->assertNotFound(); // masih draf
        $this->sebagai('hr')->post("/surat/{$s->id}/terbit")->assertSessionHasNoErrors();
        $ttd = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==';
        $this->sebagai('karyawan')->post("/saya/surat/{$s->id}/ttd", ['ttd' => $ttd, 'setuju' => 1])->assertNotFound();
        $this->sebagai('felix')->post("/saya/surat/{$s->id}/ttd", ['ttd' => $ttd, 'setuju' => 1])->assertSessionHasNoErrors();
        $this->sebagai('hr')->post("/surat/{$s->id}", ['isi' => 'Diubah setelah ditandatangani', 'judul' => 'x']);
        $this->assertStringNotContainsString('Diubah setelah', $s->refresh()->isi);
        $this->assertStringStartsWith('%PDF', $this->sebagai('felix')->get("/surat/{$s->id}/pdf")->assertOk()->getContent());
        $kode = $s->kode_verifikasi ?? $s->kode;
        $this->get("/verifikasi/{$kode}")->assertOk()->assertSee($s->nomor);
    }

    public function test_phk_perlu_orang_kedua(): void
    {
        $k = $this->orang('Slamet');
        $alasan = array_key_first(Regulasi::pada('2026-12-24')->ambil('pesangon')['alasan'] ?? ['efisiensi_rugi' => 1]);
        $x = ['karyawan_id' => $k->id, 'tanggal' => '2026-12-31', 'alasan' => $alasan];
        $this->sebagai('hr')->get('/phk?'.http_build_query($x))->assertOk();
        $this->sebagai('hr')->post('/phk', $x)->assertSessionHasNoErrors();
        $p = PenyelesaianAkhir::latest('id')->first();
        $this->sebagai('hr')->post("/phk/{$p->id}/setujui");
        $this->assertNotSame('disetujui', $p->refresh()->status);
        $p->update(['dibuat_oleh' => User::where('email', 'pemilik@contoh.test')->value('id')]);
        $this->sebagai('pemilik')->post("/phk/{$p->id}/setujui")->assertSessionHasErrors('status');
        $p->update(['dibuat_oleh' => User::where('email', 'hr@contoh.test')->value('id')]);
        $this->sebagai('pemilik')->post("/phk/{$p->id}/setujui")->assertSessionHasNoErrors();
        $this->assertSame('disetujui', $p->refresh()->status);
    }

    public function test_linimasa_pujian_poin_dan_ruang(): void
    {
        $this->sebagai('karyawan')->post('/saya/linimasa', ['isi' => '<script>alert(1)</script> Halo semua'])->assertSessionHasNoErrors();
        $this->sebagai('felix')->get('/saya/linimasa')->assertOk()->assertSee('Halo semua')->assertDontSee('<script>alert(1)</script>', false);
        $this->sebagai('karyawan')->post('/saya/pujian', ['ke_id' => $this->orang('Felix')->id, 'jenis' => 'pujian', 'isi' => 'Terima kasih', 'poin' => 10, 'terbuka' => 1])->assertSessionHasNoErrors();
        $this->sebagai('karyawan')->post('/saya/pujian', ['ke_id' => $this->orang('Citra')->id, 'jenis' => 'pujian', 'isi' => 'Untuk saya', 'poin' => 10])->assertNotFound();
        $r = ['ruang_id' => Ruang::value('id'), 'tanggal' => '2027-01-05', 'mulai' => '09:00', 'selesai' => '10:00', 'keperluan' => 'Rapat', 'peserta' => 2];
        $this->sebagai('karyawan')->post('/saya/ruang', $r)->assertSessionHasNoErrors();
        $this->sebagai('felix')->post('/saya/ruang', ['mulai' => '09:30', 'selesai' => '10:30'] + $r)->assertSessionHasErrors('mulai');
    }

    public function test_laporan_buatan_sendiri_tidak_membuka_kolom_terlarang(): void
    {
        $this->sebagai('hr')->post('/laporan/kustom', ['nama' => 'Daftar', 'sumber' => 'karyawan', 'kolom' => ['nama', 'gaji_pokok'], 'jadwal' => 'tidak'])->assertSessionHasNoErrors();
        $id = DB::table('laporan_kustom')->max('id');
        $this->sebagai('hr')->get("/laporan/kustom/$id")->assertOk()->assertSee('Citra');
        $r = $this->sebagai('atasan')->get("/laporan/kustom/$id");
        if ($r->getStatusCode() === 200) {
            $r->assertDontSee('14.000.000')->assertDontSee($this->orang('Joko')->nama);
        }
        foreach (array_keys(LaporanSiap::DAFTAR) as $l) {
            $this->sebagai('hr')->get("/laporan/$l?unduh=csv")->assertOk();
            $this->sebagai('pemilik')->get("/laporan/$l?unduh=xlsx")->assertOk();
        }
    }
}
