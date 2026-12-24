<?php

namespace Tests\Feature;

use App\Dukungan\Menu;
use App\Models\Dasar;
use App\Models\JenisCuti;
use App\Models\Karyawan;
use App\Modul\Kolom;
use App\Modul\Modul;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Tiap modul data: tambah, lihat, ubah, ekspor, templat impor, dan hapus lewat halaman yang sesungguhnya. */
class ModulTest extends TestCase
{
    use RefreshDatabase;

    public static function modul(): array
    {
        $h = [];
        foreach (glob(__DIR__.'/../../app/Modul/definisi/*.php') as $f) {
            foreach (array_keys(require $f) as $k) {
                $h[$k] = [$k];
            }
        }

        return $h;
    }

    /** Isian yang tidak bisa ditebak dari jenis kolomnya saja. */
    private function khusus(string $k): array
    {
        $citra = $this->orang('Citra')->id;
        $felix = $this->orang('Felix')->id;

        return match ($k) {
            'cuti' => ['karyawan_id' => $felix, 'jenis_cuti_id' => JenisCuti::where('kode', 'TAHUNAN')->value('id'), 'mulai' => '2026-12-28', 'selesai' => '2026-12-28'],
            'lembur' => ['tanggal' => '2026-12-28', 'mulai' => '17:00', 'selesai' => '19:00', 'persetujuan_karyawan' => 1],
            'koreksi_absen' => ['tanggal' => '2026-12-23', 'masuk' => '08:00', 'pulang' => '17:00'],
            'klaim' => ['jumlah' => 50_000, 'disetujui' => ''],
            'kontrak' => ['jenis' => 'PKWT', 'mulai' => '2027-01-01', 'selesai' => '2027-12-31', 'perpanjangan_ke' => 0],
            'komponen_gaji' => ['cara' => 'rumus', 'rumus' => 'hadir * 1000', 'kode' => 'uji_baru'],
            'gaji_di_muka' => ['karyawan_id' => $citra, 'jumlah' => 100_000, 'tanggal' => '2026-12-24'],
            'pinjaman' => ['tenor' => 5],
            'pesan_ruang' => ['mulai' => '2027-03-01T09:00', 'selesai' => '2027-03-01T10:00'],
            'tukar_shift' => ['karyawan_id' => $citra, 'dengan_id' => $felix, 'tanggal' => '2026-12-28', 'tanggal_ganti' => '2026-12-29'],
            'siklus_kinerja' => ['bobot_kpi' => 50, 'bobot_kompetensi' => 30, 'bobot_perilaku' => 20],
            'alur_persetujuan' => ['jenis' => 'cuti', 'langkah' => [['penyetuju' => 'atasan', 'batas_jam' => 24]]],
            'delegasi' => ['dari_id' => $citra, 'ke_id' => $felix],
            'tes', 'kursus' => ['soal' => [['tanya' => 'Dua tambah dua?', 'pilihan' => "3\n4", 'kunci' => 2]]],
            'webhook' => ['alamat' => 'https://93.184.215.14/terima'],
            'departemen', 'perusahaan', 'tujuan' => ['induk_id' => ''],
            'karyawan' => ['atasan_id' => ''],
            default => [],
        };
    }

    private function isi(Modul $m, bool $lengkap = true): array
    {
        $h = [];
        foreach ($m->kolom as $n => $c) {
            if (! isset($c->opsi['terkunci']) && ($lengkap || $c->wajib())) {
                $h[$n] = $this->nilai($c);
            }
        }

        return array_filter($this->khusus($m->kunci) + $h, fn ($v) => $v !== null);
    }

    private function nilai(Kolom $c): mixed
    {
        static $no = 0;
        $no++;

        return match ($c->tipe) {
            'angka' => max(3, (int) ($c->opsi['min'] ?? 0)), 'desimal' => 2.5, 'uang' => 250_000, 'koordinat' => 6.25,
            'tanggal' => isset($c->opsi['setelah']) ? '2027-03-05' : '2027-03-01', 'waktu' => isset($c->opsi['setelah']) ? '2027-03-01T11:00' : '2027-03-01T09:00', 'jam' => '08:30',
            'email' => "uji$no@contoh.test", 'tautan' => 'https://contoh.test/a', 'ya' => 1, 'pilih' => (string) array_key_first($c->pilihan), 'banyak' => [array_key_first($c->pilihan)],
            'relasi' => array_key_first(Menu::pilihanRelasi($c)),
            'berkas' => UploadedFile::fake()->createWithContent('uji.pdf', "%PDF-1.4 $no"), 'gambar' => UploadedFile::fake()->image('uji.png', 20, 20),
            'daftar' => "satu\ndua", 'minggu' => [1 => 1, 2 => 1, 3 => 1, 4 => 1, 5 => 1, 6 => '', 7 => ''], 'warna' => '#336699',
            'baris' => [array_map(fn ($k) => $this->nilai($k), $c->isi)],
            default => "Uji $no",
        };
    }

    #[DataProvider('modul')]
    public function test_daur_hidup(string $kunci): void
    {
        Storage::fake('local');
        $this->sebagai('pemilik');
        $m = Modul::ambil($kunci);

        // Data yang sudah ada: buka formulir ubah, kirim apa adanya, dan isinya tidak boleh berubah.
        foreach ($m->model::latest('id')->limit(2)->get() as $x) {
            $html = $this->get("/m/{$kunci}/{$x->id}/ubah")->assertOk()->getContent();
            $kirim = $this->dariHalaman($html, $m, $x);
            $r = $this->post("/m/{$kunci}/{$x->id}", $kirim);
            $e = session('errors');
            $galat = is_array($e) ? Arr::flatten($e) : ($e?->all() ?? []);
            $galat = array_diff($galat, [':message']);
            $boleh = array_filter($galat, fn ($g) => ! preg_match('/sudah masuk|sudah lewat|belum lewat|Sisa|bentrok|sudah punya|paling lama/', $g));
            $this->assertSame('', implode(' | ', $boleh), "ubah {$kunci}#{$x->id}");
            if (! $galat) {
                $r->assertRedirect();
                $baru = $m->model::findOrFail($x->id);
                foreach ($m->kolom as $n => $c) {
                    if (! in_array($c->tipe, ['baris'], true)) {
                        $this->assertEquals($x->$n ?? '', $baru->$n ?? '', "{$kunci}#{$x->id} kolom $n berubah setelah disimpan apa adanya");
                    }
                }
            }
        }
        $this->get("/m/{$kunci}/ekspor")->assertOk();
        $this->get("/m/{$kunci}?cari=a&urut=id")->assertOk();
        if (! $m->bolehTambah) {
            $this->get("/m/{$kunci}/baru")->assertNotFound();
            $this->post("/m/{$kunci}", [])->assertNotFound();

            return;
        }
        $this->get("/m/{$kunci}/templat")->assertOk();
        $this->get("/m/{$kunci}/baru")->assertOk();
        if ($kunci === 'alur_persetujuan') { // satu alur untuk tiap jenis, semuanya sudah ada di data awal
            $m->model::where('jenis', 'cuti')->delete();
        }
        $lama = (int) $m->model::max('id');
        $this->post("/m/{$kunci}", $isi = $this->isi($m))->assertSessionHasNoErrors()->assertRedirect();
        $x = $m->model::where('id', '>', $lama)->orderBy('id')->first();
        $this->assertNotNull($x, "$kunci tidak tersimpan");
        foreach ($isi as $n => $v) {
            if (is_string($v) && $m->kolom[$n]->tipe === 'teks' && ! in_array($n, ['kode', 'nama', 'slug'], true)) {
                $this->assertSame($v, (string) $x->$n, "$kunci.$n");
            }
        }
        $this->get("/m/{$kunci}/{$x->id}")->assertOk();
        $this->get("/m/{$kunci}/{$x->id}/ubah")->assertOk();
        $wajib = array_filter($m->kolom, fn ($c) => $c->wajib() && ! isset($c->opsi['terkunci']) && ! in_array($c->tipe, ['ya'], true));
        if ($wajib) {
            $this->post("/m/{$kunci}", [])->assertSessionHasErrors(array_key_first($wajib));
        }
        if ($m->bolehHapus) {
            $r = $this->delete("/m/{$kunci}/{$x->id}")->assertRedirect();
            if (! session('errors') && ! session('gagal')) {
                $this->assertNull($m->model::find($x->id));
            }
        }
    }

    /** Nilai yang akan dikirim peramban bila formulir dibuka lalu langsung disimpan. */
    private function dariHalaman(string $html, Modul $m, Dasar $x): array
    {
        $d = new \DOMDocument;
        @$d->loadHTML('<?xml encoding="utf-8"?>'.$html);
        $p = new \DOMXPath($d);
        $kirim = [];
        $f = $p->query('//form[@enctype]')->item(0);
        foreach ($p->query('.//input[@name]|.//select[@name]|.//textarea[@name]', $f) as $e) {
            $n = $e->getAttribute('name');
            $t = $e->getAttribute('type');
            if ($t === 'file' || (in_array($t, ['checkbox', 'radio'], true) && ! $e->hasAttribute('checked'))) {
                continue;
            }
            $v = $e->nodeName === 'textarea' ? $e->textContent : $e->getAttribute('value');
            if ($e->nodeName === 'select') {
                $o = $p->query('.//option[@selected]', $e)->item(0) ?? $p->query('.//option', $e)->item(0);
                $v = $o?->getAttribute('value') ?? '';
            }
            $kirim[] = urlencode($n).'='.urlencode($v);
        }
        parse_str(implode('&', $kirim), $h);
        foreach ($m->kolom as $n => $c) {
            if ($c->tipe === 'baris' && ! isset($c->opsi['terkunci'])) { // baris diisi skrip di peramban
                $h[$n] = array_map(fn ($b) => array_map(fn ($v) => is_array($v) ? implode("\n", $v) : $v, (array) $b), (array) $x->$n);
            }
        }

        return $h;
    }

    public function test_impor_karyawan_dari_excel(): void
    {
        $isi = fn (array $baris) => UploadedFile::fake()->createWithContent('karyawan.csv', implode("\n", array_map(fn ($b) => implode(',', $b), $baris)));
        $m = Modul::ambil('karyawan');
        $l = fn (string $n) => $m->kolom[$n]->label;
        $kepala = [$l('nik_karyawan').' *', $l('nama').' *', $l('perusahaan_id'), $l('tanggal_masuk'), $l('gaji_pokok'), $l('status_kerja'), $l('jenis_kelamin')];
        $jk = array_values($m->kolom['jenis_kelamin']->pilihan)[0];
        $pt = 'PT Contoh Nusantara';
        $this->sebagai('hr')->post('/m/karyawan/impor', ['berkas_impor' => $isi([$kepala, ['X-1', 'Tokoh Satu', $pt, '2027-01-04', '7000000', 'PKWTT', $jk], ['X-2', 'Tokoh Dua', 'PT Entah', '2027-01-04', '7000000', 'PKWTT', $jk]])])->assertSessionHas('gagal');
        $this->assertDatabaseMissing('karyawan', ['nik_karyawan' => 'X-1']); // semua atau tidak sama sekali
        $this->sebagai('hr')->post('/m/karyawan/impor', ['berkas_impor' => $isi([$kepala, ['X-1', 'Tokoh Satu', $pt, '2027-01-04', '7000000', 'PKWTT', $jk], ['X-2', 'Tokoh Dua', $pt, '04/01/2027', '8.000.000', 'PKWTT', $jk]])])->assertSessionHasNoErrors()->assertSessionHas('ok');
        $k = Karyawan::where('nik_karyawan', 'X-2')->first();
        $this->assertSame([8_000_000, '2027-01-04'], [$k->gaji_pokok, $k->tanggal_masuk->toDateString()]);
    }
}
