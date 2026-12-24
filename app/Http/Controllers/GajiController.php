<?php

namespace App\Http\Controllers;

use App\Dukungan\Audit;
use App\Dukungan\Lingkup;
use App\Layanan\EksporGaji;
use App\Layanan\TabelBerkas;
use App\Layanan\TugasHarian;
use App\Models\BuktiPotong;
use App\Models\HasilKinerja;
use App\Models\Karyawan;
use App\Models\KelompokGaji;
use App\Models\PeriodeGaji;
use App\Models\Perusahaan;
use App\Models\Regulasi as DataRegulasi;
use App\Models\RiwayatKarier;
use App\Models\SiklusMerit;
use App\Models\SlipGaji;
use App\Models\UsulanMerit;
use App\Penggajian\Bpjs;
use App\Penggajian\HakKaryawan;
use App\Penggajian\Lembur;
use App\Penggajian\MesinGaji;
use App\Penggajian\Pph21;
use App\Penggajian\Regulasi;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class GajiController extends Controller
{
    private function periode(int $id): PeriodeGaji
    {
        abort_unless($this->u()->bisa('gaji') || $this->u()->bisa('gaji_setujui'), 403);
        $this->harusSemua();
        $p = PeriodeGaji::with('perusahaan', 'kelompokGaji', 'diajukanOleh', 'disetujuiOleh', 'dibayarOleh')->findOrFail($id);
        $this->harusPerusahaan($p->perusahaan_id);

        return $p;
    }

    public function daftar()
    {
        abort_unless($this->u()->bisa('gaji') || $this->u()->bisa('gaji_setujui'), 403);
        $this->harusSemua();

        return view('gaji.daftar', ['periode' => Lingkup::terapkan(PeriodeGaji::with('perusahaan', 'kelompokGaji')->withCount('slipGaji')->withSum('slipGaji as total_bersih', 'bersih')->withSum('slipGaji as total_biaya', 'biaya_perusahaan'), $this->u())->latest('selesai')->latest('id')->paginate(20),
            'perusahaan' => Lingkup::terapkan(Perusahaan::where('aktif', true), $this->u())->get(), 'kelompok' => Lingkup::terapkan(KelompokGaji::query(), $this->u())->get(), 'kelola' => $this->u()->bisa('gaji', 'kelola')]);
    }

    public function buat(Request $r)
    {
        $this->harus('gaji', 'kelola');
        $this->harusSemua();
        $d = $r->validate(['perusahaan_id' => 'required|exists:perusahaan,id', 'kelompok_gaji_id' => 'nullable|exists:kelompok_gaji,id', 'jenis' => 'required|in:gaji,thr,bonus', 'mulai' => 'required|date', 'selesai' => 'required|date|after_or_equal:mulai', 'tanggal_bayar' => 'required|date',
            'hari_raya' => 'required_if:jenis,thr|nullable|in:'.implode(',', array_keys(MesinGaji::AGAMA)), 'tanggal_acuan' => 'required_if:jenis,thr|nullable|date', 'simulasi' => 'nullable|boolean'], ['hari_raya.required_if' => 'Pilih hari rayanya.', 'tanggal_acuan.required_if' => 'Isi tanggal hari rayanya.'], ['tanggal_acuan' => 'tanggal hari raya']);
        $this->harusPerusahaan((int) $d['perusahaan_id']);
        $selesai = Carbon::parse($d['selesai']);
        if (Carbon::parse($d['mulai'])->diffInDays($selesai) > 31 && $d['jenis'] === 'gaji') {
            throw ValidationException::withMessages(['selesai' => 'Periode gaji paling panjang satu bulan.']);
        }
        // Masa pajak mengikuti bulan pembayaran.
        $bayar = Carbon::parse($d['tanggal_bayar']);
        $simulasi = $r->boolean('simulasi');
        if ($d['jenis'] === 'gaji' && ! $simulasi && PeriodeGaji::where('perusahaan_id', $d['perusahaan_id'])->where('jenis', 'gaji')->where('simulasi', false)->where('kelompok_gaji_id', $d['kelompok_gaji_id'] ?? null)->where('mulai', '<=', $selesai->toDateString())->where('selesai', '>=', $d['mulai'])->exists()) {
            throw ValidationException::withMessages(['mulai' => 'Sudah ada periode gaji yang memakai tanggal ini.']);
        }
        $nama = match ($d['jenis']) {
            'thr' => "THR {$d['hari_raya']} {$bayar->year}", 'bonus' => 'Bonus '.tgl($bayar, 'MMMM YYYY'), default => 'Gaji '.tgl($selesai, 'MMMM YYYY')
        };
        $p = PeriodeGaji::create([...$d, 'nama' => $nama.($simulasi ? ' (simulasi)' : ''), 'tahun' => $bayar->year, 'bulan' => $bayar->month, 'simulasi' => $simulasi]);
        $n = (new MesinGaji($p))->hitung();

        return redirect("/gaji/{$p->id}")->with('ok', "Gaji {$n} karyawan sudah dihitung. Periksa peringatannya sebelum diajukan.");
    }

    public function lihat(Request $r, int $id)
    {
        $p = $this->periode($id);
        $slip = $p->slipGaji()->with('karyawan.departemen', 'karyawan.jabatan')->get()->sortBy('karyawan.nama')->values();
        $lalu = PeriodeGaji::where('perusahaan_id', $p->perusahaan_id)->where('jenis', $p->jenis)->where('kelompok_gaji_id', $p->kelompok_gaji_id)->where('simulasi', false)->whereIn('status', ['disetujui', 'dibayar'])->where('selesai', '<', $p->mulai->toDateString())->latest('selesai')->first();

        return view('gaji.lihat', ['p' => $p, 'slip' => $slip, 'lalu' => $lalu, 'slipLalu' => $lalu ? $lalu->slipGaji()->pluck('bersih', 'karyawan_id') : collect(), 'kelola' => $this->u()->bisa('gaji', 'kelola'), 'setujui' => $this->u()->bisa('gaji_setujui', 'kelola'), 'hanyaIngat' => $r->boolean('peringatan')]);
    }

    public function aksi(Request $r, int $id, string $aksi)
    {
        $p = $this->periode($id);
        $u = $this->u();
        if (in_array($aksi, ['setujui', 'dibayar'], true)) {
            $this->harus('gaji_setujui', 'kelola');
        } elseif ($aksi === 'kembalikan') {
            abort_unless($u->bisa('gaji', 'kelola') || $u->bisa('gaji_setujui', 'kelola'), 403);
        } else {
            $this->harus('gaji', 'kelola');
        }
        $pesan = match ($aksi) {
            'hitung' => (new MesinGaji($p))->hitung().' slip dihitung ulang.',
            'ajukan' => [MesinGaji::ajukan($p, $u), 'Gaji diajukan untuk disetujui.'][1],
            'setujui' => [MesinGaji::setujui($p, $u), 'Gaji disetujui. Unduh berkas bank lalu lakukan transfer.'][1],
            'kembalikan' => [MesinGaji::kembalikan($p), 'Periode dikembalikan ke draf.'][1],
            'dibayar' => [MesinGaji::tandaiDibayar($p, $u, (string) $r->input('bukti_bayar')), 'Gaji ditandai sudah dibayar dan slip dikirim ke karyawan.'][1],
            default => abort(404),
        };

        return back()->with('ok', $pesan);
    }

    public function hapus(int $id)
    {
        $this->harus('gaji', 'kelola');
        $p = $this->periode($id);
        if (! in_array($p->status, ['draf', 'dihitung'], true)) {
            return back()->with('gagal', 'Periode yang sudah diajukan tidak bisa dihapus.');
        }
        $p->delete();

        return redirect('/gaji')->with('ok', 'Periode dihapus.');
    }

    public function slip(int $id, int $slip)
    {
        $p = $this->periode($id);

        return view('gaji.slip', ['p' => $p, 's' => $p->slipGaji()->with('karyawan.perusahaan', 'karyawan.jabatan', 'karyawan.departemen', 'slipRincian')->findOrFail($slip)]);
    }

    public static function pdfSlip(SlipGaji $s)
    {
        $s->loadMissing('karyawan.perusahaan', 'karyawan.jabatan', 'karyawan.departemen', 'slipRincian', 'periodeGaji.kelompokGaji');
        $pdf = Pdf::loadView('pdf.slip', ['s' => $s, 'k' => $s->karyawan, 'p' => $s->periodeGaji])->setPaper('a4');
        $pdf->render();
        // Kata sandi: tanggal lahir DDMMYYYY, atau NIK karyawan bila tanggal lahir kosong.
        $sandi = $s->karyawan->tanggal_lahir?->format('dmY') ?? $s->karyawan->nik_karyawan;
        $pdf->getDomPDF()->getCanvas()->get_cpdf()->setEncryption($sandi, Str::random(24), ['print']);

        return $pdf->stream(Str::slug("slip {$s->periodeGaji->nama} {$s->karyawan->nama}").'.pdf');
    }

    public function pdf(int $id, int $slip)
    {
        return self::pdfSlip($this->periode($id)->slipGaji()->findOrFail($slip));
    }

    public function unduh(int $id, string $jenis)
    {
        $p = $this->periode($id);
        $this->harus('gaji');
        if (in_array($jenis, ['bank', 'bpjs', 'jurnal'], true) && ! in_array($p->status, ['disetujui', 'dibayar'], true)) {
            return back()->with('gagal', 'Berkas ini baru bisa diunduh setelah gaji disetujui.');
        }
        Audit::tulis('diekspor', 'periode_gaji', $p->id, null, ['berkas' => $jenis]);

        return match ($jenis) {
            'bank' => TabelBerkas::unduh("Transfer {$p->nama}", ['Transfer' => EksporGaji::bank($p)]),
            'bank-csv' => TabelBerkas::unduh("Transfer {$p->nama}", ['Transfer' => EksporGaji::bank($p)], 'csv'),
            'bpjs' => TabelBerkas::unduh("BPJS {$p->nama}", EksporGaji::bpjs($p)),
            'jurnal' => TabelBerkas::unduh("Jurnal {$p->nama}", ['Jurnal' => [['Tanggal', 'Akun', 'Nama akun', 'Debit', 'Kredit', 'Keterangan'], ...array_map(fn ($j) => [$p->tanggal_bayar->toDateString(), $j['akun'], $j['nama'], $j['debit'], $j['kredit'], $p->nama], EksporGaji::jurnal($p))]]),
            'rekap' => TabelBerkas::unduh("Rekap {$p->nama}", ['Rekap' => $this->rekap($p)]),
            default => abort(404),
        };
    }

    private function rekap(PeriodeGaji $p): array
    {
        $slip = $p->slipGaji()->with('karyawan.departemen', 'slipRincian')->get()->sortBy('karyawan.nama');
        $kolom = $slip->flatMap->slipRincian->unique('kode')->sortBy(fn ($r) => ['pendapatan' => 0, 'potongan' => 1, 'perusahaan' => 2, 'info' => 3][$r->jenis]);
        $isi = [['NIK', 'Nama', 'Departemen', 'PTKP', 'Hadir', ...$kolom->pluck('nama')->all(), 'Gaji bersih', 'Biaya perusahaan', 'Peringatan']];
        foreach ($slip as $s) {
            $n = $s->slipRincian->groupBy('kode')->map->sum('nominal');
            $isi[] = [$s->karyawan->nik_karyawan, $s->karyawan->nama, $s->karyawan->departemen?->nama, $s->status_ptkp, (float) $s->hari_hadir, ...$kolom->map(fn ($k) => (int) ($n[$k->kode] ?? 0))->values()->all(), $s->bersih, $s->biaya_perusahaan, implode('; ', $s->peringatan ?? [])];
        }

        return $isi;
    }

    // ---- Pajak ----

    public function pajak(Request $r)
    {
        $this->harus('gaji');
        $this->harusSemua();
        $perusahaan = Lingkup::terapkan(Perusahaan::query(), $this->u())->get();
        $c = $perusahaan->firstWhere('id', (int) $r->query('perusahaan_id')) ?? $perusahaan->first();
        $tahun = (int) $r->query('tahun', now()->year);
        $bulan = min(12, max(1, (int) $r->query('bulan', now()->month)));
        $rekap = $c ? DB::table('slip_gaji')->join('periode_gaji as p', 'p.id', '=', 'slip_gaji.periode_gaji_id')->where('p.perusahaan_id', $c->id)->where('p.tahun', $tahun)->where('p.simulasi', false)->whereIn('p.status', ['disetujui', 'dibayar'])->groupBy('p.bulan')->orderBy('p.bulan')
            ->selectRaw('p.bulan, count(distinct karyawan_id) as orang, sum(bruto_pajak) as bruto, sum(pph) as pph, sum(pph_dtp) as dtp')->get() : collect();

        return view('gaji.pajak', ['perusahaan' => $perusahaan, 'c' => $c, 'tahun' => $tahun, 'bulan' => $bulan, 'rekap' => $rekap, 'bpmp' => $c ? EksporGaji::bpmp($c, $tahun, $bulan) : [], 'bukti' => $c ? BuktiPotong::with('karyawan')->where('perusahaan_id', $c->id)->where('tahun', $tahun)->get() : collect(), 'kelola' => $this->u()->bisa('gaji', 'kelola')]);
    }

    public function unduhPajak(Request $r, string $jenis)
    {
        $this->harus('gaji');
        $this->harusSemua();
        $d = $r->validate(['perusahaan_id' => 'required|integer', 'tahun' => 'required|integer|between:2024,2100', 'bulan' => 'nullable|integer|between:1,12']);
        $this->harusPerusahaan((int) $d['perusahaan_id']);
        $c = Perusahaan::findOrFail($d['perusahaan_id']);
        Audit::tulis('diekspor', 'pajak', $c->id, null, $d + ['berkas' => $jenis]);
        if ($jenis === 'bpa1') {
            return TabelBerkas::unduh("BPA1 {$d['tahun']} {$c->nama}", ['DATA' => EksporGaji::bpa1Tabel($c, (int) $d['tahun'])]);
        }
        $b = EksporGaji::bpmp($c, (int) $d['tahun'], (int) $d['bulan']);

        return $jenis === 'xml' ? response(EksporGaji::bpmpXml($c, $b), 200, ['Content-Type' => 'application/xml', 'Content-Disposition' => 'attachment; filename="bpmp-'.$d['tahun'].'-'.$d['bulan'].'.xml"'])
            : TabelBerkas::unduh("BPMP {$d['tahun']} {$d['bulan']} {$c->nama}", ['DATA' => EksporGaji::bpmpTabel($c, $b)]);
    }

    public function terbitkanBukti(Request $r)
    {
        $this->harus('gaji', 'kelola');
        $this->harusSemua();
        $d = $r->validate(['perusahaan_id' => 'required|integer', 'tahun' => 'required|integer']);
        $this->harusPerusahaan((int) $d['perusahaan_id']);
        $n = 0;
        foreach (Karyawan::where('perusahaan_id', $d['perusahaan_id'])->orderBy('id')->get() as $k) {
            if ($a = EksporGaji::a1($k, (int) $d['tahun'])) {
                $b = BuktiPotong::firstOrNew(['karyawan_id' => $k->id, 'perusahaan_id' => $d['perusahaan_id'], 'tahun' => $d['tahun'], 'bulan_akhir' => $a['bulan_akhir']]);
                $b->nomor ??= 'A1-'.substr((string) $d['tahun'], -2).'-'.str_pad((string) $k->id, 6, '0', STR_PAD_LEFT);
                $b->fill(['bulan_awal' => $a['bulan_awal'], 'rincian' => $a, 'terbit' => true])->save();
                $n++;
            }
        }

        return back()->with($n ? 'ok' : 'gagal', $n ? "{$n} bukti potong diterbitkan dan bisa dilihat karyawan." : 'Belum ada masa pajak terakhir yang disetujui untuk tahun ini.');
    }

    public function pdfBukti(int $id)
    {
        $b = BuktiPotong::with('karyawan.jabatan', 'perusahaan')->findOrFail($id);
        $milik = $b->karyawan_id === $this->u()->karyawan_id && $b->terbit;
        abort_unless($milik || ($this->u()->bisa('gaji') && Lingkup::boleh($this->u(), $b->karyawan_id)), 404);

        return Pdf::loadView('pdf.a1', ['b' => $b, 'k' => $b->karyawan, 'a' => $b->rincian])->setPaper('a4')->stream("bukti-potong-{$b->nomor}.pdf");
    }

    // ---- Aturan dan tarif ----

    public function aturan()
    {
        $this->harus('gaji');

        return view('gaji.aturan', ['aturan' => DataRegulasi::orderBy('nama')->orderByDesc('berlaku')->get()->groupBy('kode'), 'kelola' => $this->u()->bisa('gaji', 'kelola') && $this->u()->lingkup() === 'semua']);
    }

    public function ubahAturan(int $id)
    {
        $this->harus('gaji', 'kelola');
        $this->harusSemua();

        return view('gaji.aturan-ubah', ['a' => DataRegulasi::findOrFail($id)]);
    }

    /** Versi baru dibuat bila tanggal berlakunya berbeda, supaya gaji lama tetap bisa dihitung dengan aturan lama. */
    public function simpanAturan(Request $r, int $id)
    {
        $this->harus('gaji', 'kelola');
        $this->harusSemua();
        $a = DataRegulasi::findOrFail($id);
        $d = $r->validate(['berlaku' => 'required|date', 'sampai' => 'nullable|date|after_or_equal:berlaku', 'sumber' => 'required|string|max:500', 'nilai' => 'nullable|json', 'n' => 'nullable|array'], ['nilai.json' => 'Isi angka tidak bisa dibaca. Periksa koma dan kurungnya.'], ['berlaku' => 'tanggal berlaku', 'sumber' => 'dasar aturan']);
        $nilai = filled($d['nilai'] ?? null) ? json_decode($d['nilai'], true) : self::isiUlang($a->nilai, $r->input('n', []));
        self::samaBentuk($a->nilai, $nilai);
        $tgl = Carbon::parse($d['berlaku'])->toDateString();
        $x = $a->berlaku->toDateString() === $tgl ? $a : (DataRegulasi::where('kode', $a->kode)->where('berlaku', $tgl)->first() ?? new DataRegulasi(['kode' => $a->kode, 'nama' => $a->nama, 'berlaku' => $tgl]));
        $x->fill(['nilai' => $nilai, 'sumber' => $d['sumber'], 'sampai' => $d['sampai'] ?? null])->save();
        Regulasi::segarkan();

        return redirect('/aturan')->with('ok', $x->wasRecentlyCreated ? 'Versi baru disimpan dan berlaku mulai '.tgl($tgl).'.' : 'Aturan diperbarui.');
    }

    /** Angka dari formulir dimasukkan ke bentuk aslinya, dengan jenis nilai yang sama. */
    private static function isiUlang(array $lama, mixed $baru): array
    {
        foreach ($lama as $k => $v) {
            if (! is_array($baru) || ! array_key_exists($k, $baru)) {
                continue;
            }
            $b = $baru[$k];
            if (is_array($v)) {
                $lama[$k] = self::isiUlang($v, $b);
            } elseif (is_string($v)) {
                $lama[$k] = mb_substr((string) $b, 0, 500);
            } elseif ($b === null || $b === '') {
                $lama[$k] = $v === null ? null : throw ValidationException::withMessages(['nilai' => 'Ada angka yang kosong.']);
            } elseif (! is_numeric($b)) {
                throw ValidationException::withMessages(['nilai' => "\"{$b}\" bukan angka. Pakai titik untuk desimal."]);
            } else {
                $lama[$k] = (float) $b == (int) $b ? (int) $b : (float) $b;
            }
        }

        return $lama;
    }

    private static function samaBentuk(array $lama, mixed $baru): void
    {
        foreach ($lama as $k => $v) {
            if (is_string($k) && (! is_array($baru) || ! array_key_exists($k, $baru))) {
                throw ValidationException::withMessages(['nilai' => "Bagian \"{$k}\" tidak boleh hilang."]);
            }
            if (is_string($k) && is_array($v) !== is_array($baru[$k])) {
                throw ValidationException::withMessages(['nilai' => "Bentuk isi \"{$k}\" berubah."]);
            }
        }
    }

    // ---- Kalkulator ----

    public function kalkulator(Request $r)
    {
        $this->harus('gaji');
        $h = null;
        if ($r->query('jenis')) {
            $d = $r->validate(['jenis' => 'required|in:gaji,thr,lembur', 'tanggal' => 'required|date', 'pokok' => 'required|integer|min:0|max:999999999999', 'tetap' => 'nullable|integer|min:0', 'ptkp' => 'nullable|string', 'metode' => 'nullable|in:gross,gross_up', 'risiko' => 'nullable|string', 'bulan' => 'nullable|integer|min:0', 'jam' => 'nullable|numeric|min:0|max:12', 'hari' => 'nullable|string']);
            $a = Regulasi::pada($d['tanggal']);
            $upah = (int) $d['pokok'] + (int) ($d['tetap'] ?? 0);
            $h = match ($d['jenis']) {
                'gaji' => $this->hitungCepat($a, $upah, $d),
                'thr' => ['thr' => (new HakKaryawan($a))->thr($upah, (int) ($d['bulan'] ?? 12))],
                'lembur' => ['sejam' => (new Lembur($a))->upahSejam((int) $d['pokok'], (int) ($d['tetap'] ?? 0)), 'kali' => (new Lembur($a))->pengali((float) ($d['jam'] ?? 1), $d['hari'] ?? 'hari_kerja'), 'upah' => (new Lembur($a))->hitung((float) ($d['jam'] ?? 1), $d['hari'] ?? 'hari_kerja', (int) $d['pokok'], (int) ($d['tetap'] ?? 0))],
            };
        }

        return view('gaji.kalkulator', ['h' => $h]);
    }

    private function hitungCepat(Regulasi $a, int $upah, array $d): array
    {
        $b = (new Bpjs($a))->hitung($upah, ['risiko' => $d['risiko'] ?? 'sangat_rendah']);
        $pph = new Pph21($a);
        $st = $d['ptkp'] ?? 'TK/0';
        $bruto = $upah + $b['kes_perusahaan'] + $b['jkk'] + $b['jkm'];
        $tunj = ($d['metode'] ?? 'gross') === 'gross_up' ? $pph->grossUpBulanan($st, $bruto) : 0;
        $pajak = $pph->bulanan($st, $bruto + $tunj);
        $potong = $b['kes_karyawan'] + $b['jht_karyawan'] + $b['jp_karyawan'];
        $setahun = $pph->masaTerakhir($st, ($bruto + $tunj) * 12, 12, ($b['jht_karyawan'] + $b['jp_karyawan']) * 12, 0, $pajak * 11);

        return ['bpjs' => $b, 'bruto' => $bruto + $tunj, 'tarif' => $pph->tarifTer($st, $bruto + $tunj), 'pph' => $pajak, 'tunjangan' => $tunj, 'bersih' => $upah + $tunj - $potong - $pajak, 'biaya' => $upah + $tunj + $b['kes_perusahaan'] + $b['jht_perusahaan'] + $b['jp_perusahaan'] + $b['jkk'] + $b['jkm'], 'desember' => $setahun['pph_masa_ini'], 'setahun' => $setahun['pph_setahun']];
    }

    // ---- Kenaikan gaji (merit) ----

    public function merit(Request $r)
    {
        $this->harus('gaji');
        $this->harusSemua();
        $siklus = SiklusMerit::latest('id')->get();
        $s = $siklus->firstWhere('id', (int) $r->query('id')) ?? $siklus->first();
        $usul = $s ? UsulanMerit::with('karyawan.jabatan.grade', 'karyawan.departemen')->where('siklus_merit_id', $s->id)->get()->filter(fn ($u) => Lingkup::boleh($this->u(), $u->karyawan_id))->sortBy('karyawan.nama')->values() : collect();

        return view('gaji.merit', ['siklus' => $siklus, 's' => $s, 'usul' => $usul, 'terpakai' => $usul->sum(fn ($u) => $u->gaji_baru - $u->gaji_lama), 'kelola' => $this->u()->bisa('gaji', 'kelola')]);
    }

    public function buatMerit(Request $r)
    {
        $this->harus('gaji', 'kelola');
        $this->harusSemua();
        $d = $r->validate(['nama' => 'required|string|max:190', 'berlaku' => 'required|date', 'anggaran' => 'required|integer|min:0', 'm.*' => 'nullable|numeric|min:0|max:100'], [], ['anggaran' => 'anggaran per bulan']);
        $m = $r->input('m', []);
        $s = SiklusMerit::create(['nama' => $d['nama'], 'tahun' => Carbon::parse($d['berlaku'])->year, 'anggaran' => $d['anggaran'], 'berlaku' => $d['berlaku'], 'matriks' => ['Istimewa' => (float) ($m[0] ?? 10), 'Sangat baik' => (float) ($m[1] ?? 7), 'Baik' => (float) ($m[2] ?? 5), 'Cukup' => (float) ($m[3] ?? 2), 'Kurang' => (float) ($m[4] ?? 0)]]);
        foreach (Lingkup::karyawan(Karyawan::where('karyawan.status', 'aktif')->where('gaji_pokok', '>', 0), $this->u())->get() as $k) {
            $h = HasilKinerja::where('karyawan_id', $k->id)->latest('id')->first();
            $persen = $s->matriks[$h?->predikat ?? 'Baik'] ?? 0;
            UsulanMerit::create(['siklus_merit_id' => $s->id, 'karyawan_id' => $k->id, 'nilai_kinerja' => $h ? ($h->nilai_kalibrasi ?: $h->nilai_akhir) : null, 'gaji_lama' => $k->gaji_pokok, 'persen' => $persen, 'gaji_baru' => (int) (round($k->gaji_pokok * (1 + $persen / 100) / 1000) * 1000)]);
        }

        return redirect("/merit?id={$s->id}")->with('ok', 'Usulan kenaikan dibuat dari hasil penilaian terakhir. Sesuaikan per orang sebelum diterapkan.');
    }

    public function simpanMerit(Request $r, int $id)
    {
        $this->harus('gaji', 'kelola');
        $this->harusSemua();
        $s = SiklusMerit::findOrFail($id);
        abort_if($s->status === 'diterapkan', 422, 'Siklus ini sudah diterapkan.');
        $p = $r->validate(['persen' => 'required|array', 'persen.*' => 'numeric|min:0|max:100'])['persen'];
        foreach (UsulanMerit::where('siklus_merit_id', $id)->get() as $u) {
            if (isset($p[$u->id])) {
                $u->update(['persen' => $p[$u->id], 'gaji_baru' => (int) (round($u->gaji_lama * (1 + $p[$u->id] / 100) / 1000) * 1000)]);
            }
        }
        if ($r->input('aksi') === 'terapkan') {
            $this->harus('gaji_setujui', 'kelola');
            $total = UsulanMerit::where('siklus_merit_id', $id)->get()->sum(fn ($u) => $u->gaji_baru - $u->gaji_lama);
            if ($s->anggaran && $total > $s->anggaran) {
                throw ValidationException::withMessages(['persen' => 'Total kenaikan '.rp($total).' melebihi anggaran '.rp($s->anggaran).' per bulan.']);
            }
            DB::transaction(function () use ($id, $s) {
                foreach (UsulanMerit::where('siklus_merit_id', $id)->where('diterapkan', false)->whereColumn('gaji_baru', '>', 'gaji_lama')->get() as $u) {
                    RiwayatKarier::create(['karyawan_id' => $u->karyawan_id, 'jenis' => 'kenaikan_gaji', 'berlaku' => $s->berlaku, 'gaji_lama' => $u->gaji_lama, 'gaji_baru' => $u->gaji_baru, 'alasan' => $s->nama]);
                    $u->update(['diterapkan' => true]);
                }
                $s->update(['status' => 'diterapkan']);
            });
            TugasHarian::terapkanKarier();

            return back()->with('ok', 'Kenaikan dijadwalkan berlaku '.tgl($s->berlaku).'.');
        }

        return back()->with('ok', 'Usulan disimpan.');
    }
}
