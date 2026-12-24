<?php

namespace App\Penggajian;

use App\Dukungan\Audit;
use App\Layanan\Kehadiran;
use App\Layanan\Otomasi;
use App\Layanan\Pemberitahuan;
use App\Models\Angsuran;
use App\Models\GajiDiMuka;
use App\Models\HasilBorongan;
use App\Models\Karyawan;
use App\Models\Klaim;
use App\Models\KomponenGaji;
use App\Models\Lembur as DataLembur;
use App\Models\Natura;
use App\Models\Pengaturan;
use App\Models\PenghasilanLain;
use App\Models\PeriodeGaji;
use App\Models\Pinjaman;
use App\Models\SaldoPajakAwal;
use App\Models\ShiftTerbukaAmbil;
use App\Models\SlipGaji;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class MesinGaji
{
    /** Status yang angkanya sudah pasti dan ikut dihitung sebagai masa sebelumnya. */
    private const PASTI = ['disetujui', 'dibayar'];

    private Regulasi $aturan;

    private Pph21 $pph;

    private Collection $komponen;

    public function __construct(private PeriodeGaji $periode)
    {
        $this->aturan = Regulasi::pada($periode->tanggal_bayar);
        $this->pph = new Pph21($this->aturan);
        $this->komponen = KomponenGaji::where('aktif', true)->orderBy('urutan')->orderBy('id')->get();
    }

    public function peserta(): Collection
    {
        $p = $this->periode;

        return Karyawan::with(['perusahaan', 'polaKerja', 'lokasi', 'jabatan.grade', 'komponenKaryawan'])
            ->where('perusahaan_id', $p->perusahaan_id)
            ->when($p->kelompok_gaji_id, fn ($q) => $q->where('kelompok_gaji_id', $p->kelompok_gaji_id))
            ->where('tanggal_masuk', '<=', $p->selesai->toDateString())
            ->where(fn ($q) => $q->whereNull('tanggal_keluar')->orWhere('tanggal_keluar', '>=', $p->mulai->toDateString()))
            ->when($p->jenis === 'thr', fn ($q) => $q->where('status', 'aktif')->when($p->hari_raya, fn ($w) => $w->whereIn('agama', self::AGAMA[$p->hari_raya] ?? [])))
            ->orderBy('nama')->get();
    }

    public const AGAMA = ['Idulfitri' => ['Islam'], 'Natal' => ['Kristen', 'Katolik'], 'Nyepi' => ['Hindu'], 'Waisak' => ['Buddha'], 'Imlek' => ['Konghucu']];

    public function hitung(): int
    {
        $p = $this->periode;
        if (! in_array($p->status, ['draf', 'dihitung'], true)) {
            throw ValidationException::withMessages(['status' => 'Periode yang sudah diajukan atau disetujui tidak bisa dihitung ulang. Kembalikan ke draf dulu.']);
        }

        return DB::transaction(function () use ($p) {
            $n = 0;
            $ada = [];
            foreach ($this->peserta() as $k) {
                $h = $this->hitungKaryawan($k);
                if ($h === null) {
                    continue;
                }
                $slip = SlipGaji::updateOrCreate(['periode_gaji_id' => $p->id, 'karyawan_id' => $k->id], $h['slip']);
                DB::table('slip_rincian')->where('slip_gaji_id', $slip->id)->delete();
                DB::table('slip_rincian')->insert(array_map(fn ($r, $i) => ['slip_gaji_id' => $slip->id, 'urutan' => $i, 'keterangan' => null, 'akun' => null, 'kena_pajak' => false, ...$r, 'created_at' => now(), 'updated_at' => now()], $h['rincian'], array_keys($h['rincian'])));
                $ada[] = $slip->id;
                $n++;
            }
            SlipGaji::where('periode_gaji_id', $p->id)->whereNotIn('id', $ada)->get()->each->delete();
            $p->update(['status' => 'dihitung', 'dihitung_pada' => now()]);

            return $n;
        });
    }

    public function hitungKaryawan(Karyawan $k): ?array
    {
        return match ($this->periode->jenis) {
            'thr' => $this->thr($k),
            'bonus' => $this->bonus($k),
            default => $this->gaji($k),
        };
    }

    /** Upah pokok dan tunjangan tetap sebulan penuh, dasar BPJS, THR, dan lembur. */
    public function dasar(Karyawan $k): array
    {
        $hariSebulan = $this->hariSebulan($k);
        $pokok = $k->jenis_upah === 'harian' ? $k->upah_harian * $hariSebulan : ($k->jenis_upah === 'borongan' ? $this->rataBorongan($k) : $k->gaji_pokok);
        $tetap = $tidak = $bpjs = $thr = 0;
        $tgl = $this->periode->selesai->toDateString();
        foreach ($this->komponenUntuk($k, $tgl) as [$c, $nominal]) {
            if ($c->jenis !== 'pendapatan' || $c->cara === 'rumus') {
                continue;
            }
            $n = match ($c->cara) {
                'persen_pokok' => (int) round($pokok * $nominal / 10000), 'per_hadir' => $nominal * $hariSebulan, default => $nominal
            };
            $c->sifat === 'tetap' ? $tetap += $n : $tidak += $n;
            $bpjs += $c->dasar_bpjs ? $n : 0;
            $thr += $c->dasar_thr ? $n : 0;
        }

        return ['pokok' => (int) $pokok, 'tetap' => $tetap, 'tidak_tetap' => $tidak, 'bpjs' => (int) $pokok + $bpjs, 'thr' => (int) $pokok + $thr];
    }

    /** Pembagi upah harian menjadi bulanan: 25 hari untuk 6 hari kerja, 21 hari untuk 5 hari kerja. */
    private function hariSebulan(Karyawan $k): int
    {
        $pola = $k->polaKerja ? count(array_filter($k->polaKerja->hari)) : ($k->perusahaan->pola_hari ?: 5);

        return $pola >= 6 ? 25 : 21;
    }

    private function rataBorongan(Karyawan $k): int
    {
        $sejak = max($k->tanggal_masuk->toDateString(), $this->periode->selesai->copy()->subYear()->toDateString());
        $bulan = max(1, HakKaryawan::bulanPenuh($sejak, $this->periode->selesai->copy()->addDay()));

        return (int) round(HasilBorongan::where('karyawan_id', $k->id)->whereBetween('tanggal', [$sejak, $this->periode->selesai->toDateString()])->sum('total') / $bulan);
    }

    /** @return array<int, array{0:KomponenGaji,1:int}> */
    private function komponenUntuk(Karyawan $k, string $tgl): array
    {
        $milik = $k->komponenKaryawan->filter(fn ($x) => (! $x->mulai || $x->mulai->toDateString() <= $tgl) && (! $x->selesai || $x->selesai->toDateString() >= $this->periode->mulai->toDateString()))->keyBy('komponen_gaji_id');
        $hasil = [];
        foreach ($this->komponen as $c) {
            if ($m = $milik[$c->id] ?? null) {
                $hasil[] = [$c, $m->nominal ?: $c->nominal];
            } elseif ($c->untuk_semua) {
                $hasil[] = [$c, $c->nominal];
            }
        }

        return $hasil;
    }

    private function gaji(Karyawan $k): array
    {
        $p = $this->periode;
        $rekap = Kehadiran::rekap($k, $p->mulai, $p->selesai);
        $dasar = $this->dasar($k);
        $r = [];
        $pakai = [];
        $ingat = [];
        $tambah = function (string $kode, string $nama, string $jenis, int|float $n, bool $kena = true, ?string $ket = null, ?string $akun = null) use (&$r) {
            $n = (int) round($n);
            if ($n !== 0) {
                $r[] = ['kode' => $kode, 'nama' => $nama, 'jenis' => $jenis, 'nominal' => $n, 'kena_pajak' => $kena, 'keterangan' => $ket ? mb_substr($ket, 0, 190) : null, 'akun' => $akun];
            }
        };
        $prorata = $rekap['hari_kerja'] > 0 ? $rekap['hari_aktif'] / $rekap['hari_kerja'] : 1.0;
        $kunciPeriode = fn ($q) => $q->where(fn ($w) => $w->whereNull('periode_gaji_id')->orWhere('periode_gaji_id', $p->id));

        // 1. Upah pokok
        if ($k->jenis_upah === 'harian') {
            $hariBayar = $rekap['hadir'] + $rekap['cuti'] - $rekap['potong_cuti'];
            $pokok = (int) round($k->upah_harian * $hariBayar);
            $tambah('POKOK', 'Upah harian', 'pendapatan', $pokok, true, angka($hariBayar).' hari x '.rp($k->upah_harian));
        } elseif ($k->jenis_upah === 'borongan') {
            $h = $kunciPeriode(HasilBorongan::where('karyawan_id', $k->id)->whereBetween('tanggal', [$p->mulai->toDateString(), $p->selesai->toDateString()]))->get();
            $pokok = (int) $h->sum('total');
            $pakai['hasil_borongan'] = $h->pluck('id')->all();
            $tambah('POKOK', 'Upah borongan', 'pendapatan', $pokok, true, $h->count().' catatan hasil kerja');
        } else {
            $pokok = (int) round($k->gaji_pokok * $prorata);
            $tambah('POKOK', 'Gaji pokok', 'pendapatan', $pokok, true, $prorata < 1 ? angka($rekap['hari_aktif']).' dari '.angka($rekap['hari_kerja']).' hari kerja' : null);
        }

        // 2. Lembur yang disetujui
        $lembur = DataLembur::where('karyawan_id', $k->id)->where('status', 'disetujui')->where('kompensasi', 'uang')->whereBetween('tanggal', [$p->mulai->toDateString(), $p->selesai->toDateString()])->get();
        $hitungLembur = new Lembur($this->aturan);
        $uangLembur = 0;
        $minggu = [];
        foreach ($lembur as $l) {
            $upah = $hitungLembur->hitung($l->jam, $l->jenis_hari, $dasar['pokok'], $dasar['tetap'], $dasar['tidak_tetap']);
            $uangLembur += $upah;
            if ($l->jenis_hari === 'hari_kerja') {
                $minggu[$l->tanggal->isoFormat('GGGG-WW')] = ($minggu[$l->tanggal->isoFormat('GGGG-WW')] ?? 0) + $l->jam;
            }
        }
        $batas = $this->aturan->ambil('lembur', 'maks_jam_minggu');
        if ($minggu && max($minggu) > $batas) {
            $ingat[] = 'Lembur '.angka(max($minggu)).' jam dalam seminggu, melebihi batas '.$batas.' jam';
        }
        $jamLembur = round($lembur->sum('jam'), 2);

        // 3. Komponen
        $masaKerja = HakKaryawan::bulanPenuh($k->tanggal_masuk, $p->selesai);
        $var = ['pokok' => $dasar['pokok'], 'pokok_dibayar' => $pokok, 'tunjangan_tetap' => $dasar['tetap'], 'hadir' => $rekap['hadir'], 'hari_kerja' => $rekap['hari_kerja'], 'alpa' => $rekap['alpa'], 'cuti' => $rekap['cuti'],
            'telat_kali' => $rekap['telat_kali'], 'telat_menit' => $rekap['telat_menit'], 'pulang_cepat_menit' => $rekap['pulang_cepat_menit'], 'jam_lembur' => $jamLembur, 'uang_lembur' => $uangLembur, 'jam_kerja' => $rekap['kerja_menit'] / 60,
            'masa_kerja_bulan' => $masaKerja, 'masa_kerja_tahun' => intdiv($masaKerja, 12), 'upah_harian' => $k->upah_harian, 'tanggungan' => (int) substr($k->status_ptkp, -1)];
        $zakat = 0;
        $potongKena = 0;
        foreach ($this->komponenUntuk($k, $p->selesai->toDateString()) as [$c, $nominal]) {
            try {
                $n = match ($c->cara) {
                    'per_hadir' => $nominal * $rekap['hadir'],
                    'persen_pokok' => $dasar['pokok'] * $nominal / 10000 * ($c->prorata ? $prorata : 1),
                    'rumus' => Rumus::hitung((string) $c->rumus, [...$var, 'nominal' => $nominal]),
                    default => $nominal * ($c->prorata ? $prorata : 1),
                };
            } catch (InvalidArgumentException $e) {
                $ingat[] = "Rumus {$c->nama}: {$e->getMessage()}";

                continue;
            }
            $n = max(0, (int) round($n));
            $tambah($c->kode, $c->nama, $c->jenis, $n, $c->kena_pajak, null, $c->akun);
            if ($c->jenis === 'potongan' && $c->kode === 'ZAKAT') {
                $zakat += $n;
            } elseif ($c->jenis === 'potongan' && $c->kena_pajak) {
                $potongKena += $n;
            }
        }
        $tambah('LEMBUR', 'Uang lembur', 'pendapatan', $uangLembur, true, angka($jamLembur).' jam');

        $tambah('TUNJ_SHIFT', 'Tunjangan shift', 'pendapatan', $rekap['tunjangan_shift']);
        $hadirTgl = array_keys(array_filter($rekap['harian'], fn ($h) => ! empty($h['masuk'])));
        $tambah('INSENTIF_SHIFT', 'Insentif ambil shift', 'pendapatan', (int) ShiftTerbukaAmbil::with('shiftTerbuka')->where('karyawan_id', $k->id)->where('status', '!=', 'batal')->whereHas('shiftTerbuka', fn ($q) => $q->whereBetween('tanggal', [$p->mulai->toDateString(), $p->selesai->toDateString()]))->get()
            ->filter(fn ($x) => in_array($x->shiftTerbuka->tanggal->toDateString(), $hadirTgl, true))->sum(fn ($x) => $x->shiftTerbuka->insentif));

        // 4. Potongan tidak masuk dan cuti tanpa upah penuh
        if ($k->jenis_upah === 'bulanan' && $rekap['hari_kerja'] > 0) {
            $sehari = ($dasar['pokok'] + $dasar['tetap']) / $rekap['hari_kerja'];
            if (Pengaturan::nyala('potong_alpa') && $rekap['alpa'] > 0) {
                $n = (int) round($sehari * $rekap['alpa']);
                $tambah('ALPA', 'Potongan tidak masuk', 'potongan', $n, true, $rekap['alpa'].' hari');
                $potongKena += $n;
            }
            if ($rekap['potong_cuti'] > 0) {
                $n = (int) round($sehari * $rekap['potong_cuti']);
                $tambah('CUTI_POTONG', 'Potongan cuti', 'potongan', $n, true, angka($rekap['potong_cuti']).' hari setara');
                $potongKena += $n;
            }
        }

        // 5. Penghasilan dan potongan sekali jalan, natura, klaim
        foreach ($kunciPeriode(PenghasilanLain::where('karyawan_id', $k->id)->where('status', '!=', 'batal')->where('tanggal', '<=', $p->selesai->toDateString()))->get() as $x) {
            $pakai['penghasilan_lain'][] = $x->id;
            $tambah(strtoupper($x->jenis), $x->nama, $x->jenis === 'potongan' ? 'potongan' : 'pendapatan', $x->nominal, $x->kena_pajak, $x->keterangan);
            $potongKena += $x->jenis === 'potongan' && $x->kena_pajak ? $x->nominal : 0;
        }
        $natura = $kunciPeriode(Natura::where('karyawan_id', $k->id)->whereBetween('tanggal', [$p->mulai->toDateString(), $p->selesai->toDateString()]))->get();
        $pakai['natura'] = $natura->pluck('id')->all();
        $tambah('NATURA', 'Natura dan kenikmatan kena pajak', 'info', (int) $natura->sum('kena_pajak'), true);
        foreach ($kunciPeriode(Klaim::with('jenisKlaim')->where('karyawan_id', $k->id)->where('status', 'disetujui')->where('tanggal', '<=', $p->selesai->toDateString()))->get()->filter(fn ($x) => $x->jenisKlaim?->masuk_gaji) as $x) {
            $pakai['klaim'][] = $x->id;
            $tambah('KLAIM', 'Klaim '.$x->jenisKlaim->nama, 'pendapatan', $x->disetujui ?: $x->jumlah, false, tgl($x->tanggal), $x->jenisKlaim->akun);
        }

        // 6. BPJS
        $b = $this->bpjs($k, $dasar['bpjs']);
        foreach (['kes_karyawan' => ['BPJS_KES', 'BPJS Kesehatan'], 'jht_karyawan' => ['BPJS_JHT', 'BPJS JHT'], 'jp_karyawan' => ['BPJS_JP', 'BPJS JP']] as $x => [$kode, $nama]) {
            $tambah($kode, $nama, 'potongan', $b[$x], false);
        }
        foreach (['kes_perusahaan' => 'BPJS Kesehatan perusahaan', 'jht_perusahaan' => 'BPJS JHT perusahaan', 'jp_perusahaan' => 'BPJS JP perusahaan', 'jkk' => 'BPJS JKK', 'jkm' => 'BPJS JKM'] as $x => $nama) {
            $tambah('P_'.strtoupper($x), $nama, 'perusahaan', $b[$x], in_array($x, ['kes_perusahaan', 'jkk', 'jkm']));
        }

        // 7. Pajak
        $jumlah = fn (string $jenis, ?bool $kena = null) => array_sum(array_map(fn ($x) => $x['jenis'] === $jenis && ($kena === null || $x['kena_pajak'] === $kena) ? $x['nominal'] : 0, $r));
        $bruto = max(0, $jumlah('pendapatan', true) - $potongKena) + $jumlah('info', true) + $jumlah('perusahaan', true);
        $iuran = $b['jht_karyawan'] + $b['jp_karyawan'];
        $regulerPajak = $dasar['pokok'] + $dasar['tetap'];
        $pajak = $this->pajak($k, $bruto, $iuran, $zakat, true, $rekap['hadir'], $regulerPajak);
        $ingat = [...$ingat, ...$pajak['ingat']];

        // 8. Pinjaman dan gaji di muka, dibatasi supaya potongan tidak melewati batas
        $terima = $jumlah('pendapatan') - $jumlah('potongan') + $pajak['tunjangan'] - ($pajak['dtp'] ? 0 : $pajak['pph']);
        $batasPotong = (int) round($jumlah('pendapatan') * (int) Pengaturan::ambil('batas_potongan_persen') / 100);
        $terpotong = $jumlah('potongan') + ($pajak['dtp'] ? 0 : max(0, $pajak['pph'] - $pajak['tunjangan']));
        foreach ($kunciPeriode(GajiDiMuka::where('karyawan_id', $k->id)->where('status', 'disetujui')->where('tanggal', '<=', $p->selesai->toDateString()))->get() as $x) {
            $pakai['gaji_di_muka'][] = $x->id;
            $tambah('GAJI_MUKA', 'Gaji yang sudah diambil di muka', 'potongan', $x->jumlah + $x->biaya, false, tgl($x->tanggal));
            $terima -= $x->jumlah + $x->biaya;
            $terpotong += $x->jumlah + $x->biaya;
        }
        $angsuran = $kunciPeriode(Angsuran::with('pinjaman')->whereHas('pinjaman', fn ($q) => $q->where('karyawan_id', $k->id)->where('status', 'berjalan'))->where('status', 'belum')->where('jatuh_tempo', '<=', $p->selesai->toDateString()))->orderBy('jatuh_tempo')->get();
        foreach ($angsuran as $x) {
            if ($terpotong + $x->jumlah > $batasPotong || $terima < $x->jumlah) {
                $ingat[] = 'Angsuran '.rp($x->jumlah).' ditunda karena potongan akan melebihi '.Pengaturan::ambil('batas_potongan_persen').'% upah';

                continue;
            }
            $pakai['angsuran'][] = $x->id;
            $tambah('ANGSURAN', 'Angsuran '.$x->pinjaman->jenis, 'potongan', $x->jumlah, false, "ke-{$x->ke} dari {$x->pinjaman->tenor}");
            $terima -= $x->jumlah;
            $terpotong += $x->jumlah;
        }

        // 9. Pemeriksaan
        $minimum = $this->upahMinimum($k);
        if ($minimum && $regulerPajak < $minimum && $k->perusahaan->skala_usaha === 'besar' && in_array($k->status_kerja, ['PKWTT', 'PKWT'], true)) {
            $ingat[] = 'Upah '.rp($regulerPajak).' di bawah upah minimum '.rp($minimum);
        }
        if ($dasar['tetap'] > 0 && $dasar['pokok'] < ($dasar['pokok'] + $dasar['tetap']) * 0.75) {
            $ingat[] = 'Gaji pokok kurang dari 75% gaji pokok ditambah tunjangan tetap';
        }

        return $this->bungkus($k, $r, $pajak, $bruto, $iuran, $zakat, $ingat, $pakai, ['hari_kerja' => $rekap['hari_kerja'], 'hari_hadir' => $rekap['hadir'], 'hari_alpa' => $rekap['alpa'], 'hari_cuti' => $rekap['cuti'], 'jam_lembur' => $jamLembur]);
    }

    private function thr(Karyawan $k): ?array
    {
        $acuan = $this->periode->tanggal_acuan ?? $this->periode->tanggal_bayar;
        $bulan = HakKaryawan::bulanPenuh($k->tanggal_masuk, $acuan);
        $n = (new HakKaryawan($this->aturan))->thr($this->dasar($k)['thr'], $bulan);
        if ($n <= 0 || in_array($k->status_kerja, ['Magang', 'Mitra', 'Komisaris'], true)) {
            return null;
        }

        return $this->sekaliBayar($k, [['kode' => 'THR', 'nama' => 'THR '.$this->periode->hari_raya, 'jenis' => 'pendapatan', 'nominal' => $n, 'kena_pajak' => true, 'keterangan' => $bulan >= 12 ? null : "{$bulan} dari 12 bulan"]]);
    }

    private function bonus(Karyawan $k): ?array
    {
        $x = PenghasilanLain::where('karyawan_id', $k->id)->whereIn('jenis', ['bonus', 'komisi', 'insentif', 'tantiem'])->where('status', '!=', 'batal')
            ->where(fn ($w) => $w->whereNull('periode_gaji_id')->orWhere('periode_gaji_id', $this->periode->id))->where('tanggal', '<=', $this->periode->selesai->toDateString())->get();
        if ($x->isEmpty()) {
            return null;
        }

        return $this->sekaliBayar($k, $x->map(fn ($b) => ['kode' => strtoupper($b->jenis), 'nama' => $b->nama, 'jenis' => 'pendapatan', 'nominal' => $b->nominal, 'kena_pajak' => $b->kena_pajak, 'keterangan' => $b->keterangan])->all(), ['penghasilan_lain' => $x->pluck('id')->all()]);
    }

    private function sekaliBayar(Karyawan $k, array $r, array $pakai = []): array
    {
        $bruto = array_sum(array_map(fn ($x) => $x['kena_pajak'] ? $x['nominal'] : 0, $r));
        $d = $this->dasar($k);
        $pajak = $this->pajak($k, $bruto, 0, 0, false, 0, $d['pokok'] + $d['tetap']);

        return $this->bungkus($k, $r, $pajak, $bruto, 0, 0, $pajak['ingat'], $pakai);
    }

    public function bpjs(Karyawan $k, int $upah): array
    {
        $tetap = in_array($k->status_kerja, ['PKWTT', 'PKWT', 'Harian', 'Komisaris'], true);

        return (new Bpjs($this->aturan))->hitung($upah, ['kesehatan' => $tetap && $k->ikut_kes, 'jht' => $tetap && $k->ikut_jht, 'jp' => $tetap && $k->ikut_jp && $k->kewarganegaraan === 'WNI', 'jkk' => $k->ikut_jkk, 'jkm' => $k->ikut_jkm,
            'tambahan_keluarga' => $k->keluarga_tambahan, 'usia' => $k->tanggal_lahir ? (int) $k->tanggal_lahir->diffInYears($this->periode->selesai) : null, 'risiko' => $k->perusahaan->risiko_jkk, 'upah_minimum' => $this->upahMinimum($k)]);
    }

    public function upahMinimum(Karyawan $k): int
    {
        return (int) ($k->lokasi?->upah_minimum ?: $k->perusahaan->upah_minimum ?: ($this->aturan->ada('upah_minimum') ? ($this->aturan->ambil('upah_minimum')['provinsi'][$k->perusahaan->provinsi] ?? 0) : 0));
    }

    private function masaSebelumnya(Karyawan $k): Collection
    {
        return SlipGaji::query()->join('periode_gaji as pg', 'pg.id', '=', 'slip_gaji.periode_gaji_id')->where('slip_gaji.karyawan_id', $k->id)
            ->where('pg.perusahaan_id', $this->periode->perusahaan_id)->where('pg.tahun', $this->periode->tahun)->where('pg.bulan', '<=', $this->periode->bulan)->where('pg.id', '!=', $this->periode->id)
            ->where('pg.simulasi', false)->whereIn('pg.status', self::PASTI)
            ->get(['pg.bulan', 'slip_gaji.bruto_pajak', 'slip_gaji.iuran_pensiun', 'slip_gaji.zakat', 'slip_gaji.pph', 'slip_gaji.pph_dtp']);
    }

    /** @return array{pph:int,dtp:int,tunjangan:int,tarif:float,terakhir:bool,rinci:array,ingat:array} */
    private function pajak(Karyawan $k, int $bruto, int $iuran, int $zakat, bool $gajiRutin, int $hadir, int $upahTeratur): array
    {
        $p = $this->periode;
        $hasil = ['pph' => 0, 'dtp' => 0, 'tunjangan' => 0, 'tarif' => 0.0, 'terakhir' => false, 'rinci' => [], 'ingat' => []];
        if ($bruto <= 0 && ! ($gajiRutin && $p->bulan === 12)) {
            return $hasil;
        }
        $lalu = $this->masaSebelumnya($k);
        $sebulan = $lalu->where('bulan', $p->bulan);
        $brutoBulan = (int) $sebulan->sum('bruto_pajak');
        $pphBulan = (int) $sebulan->sum('pph');
        $naik = $k->metode_pajak !== 'gross';
        $status = $k->status_ptkp;

        if ($k->kewarganegaraan === 'WNA_NR') {
            $hasil['pph'] = $this->pph->pasal26($bruto);
            $hasil['rinci'] = ['cara' => 'PPh 26'];

            return $hasil;
        }
        if ($k->status_kerja === 'Mitra') {
            $hasil['pph'] = $this->pph->bukanPegawai($bruto);
            $hasil['rinci'] = ['cara' => 'Bukan pegawai, 50% x bruto x tarif Pasal 17'];

            return $hasil;
        }
        if ($k->status_kerja === 'Magang') {
            $hasil['pph'] = $this->pph->progresif($bruto);
            $hasil['rinci'] = ['cara' => 'Peserta kegiatan, bruto x tarif Pasal 17'];

            return $hasil;
        }
        if ($k->status_kerja === 'Harian' && ($k->kelompokGaji?->siklus ?? 'bulanan') !== 'bulanan') {
            $rata = $hadir > 0 ? (int) floor($bruto / $hadir) : $bruto;
            $hasil['pph'] = $this->pph->harian($rata) * max(1, $hadir);
            $hasil['rinci'] = ['cara' => 'TER harian', 'rata_sehari' => $rata, 'hari' => $hadir];

            return $this->ditanggung($k, $hasil, $rata, true);
        }

        $keluarBulanIni = $k->tanggal_keluar && $k->tanggal_keluar->year === $p->tahun && $k->tanggal_keluar->month === $p->bulan;
        $terakhir = $gajiRutin && ($p->bulan === 12 || $keluarBulanIni) && in_array($k->status_kerja, ['PKWTT', 'PKWT'], true);
        if (! $terakhir) {
            if ($naik) {
                $hasil['tunjangan'] = $this->grossUp($status, $bruto + $brutoBulan, $pphBulan);
            }
            $total = $bruto + $brutoBulan + $hasil['tunjangan'];
            $hasil['tarif'] = $this->pph->tarifTer($status, $total);
            $hasil['pph'] = $this->pph->bulanan($status, $total) - $pphBulan;
            $hasil['rinci'] = ['cara' => 'TER bulanan', 'kategori' => $this->pph->kategoriTer($status), 'tarif' => $hasil['tarif'], 'bruto_sebulan' => $total, 'sudah_dipotong_bulan_ini' => $pphBulan];

            return $this->ditanggung($k, $hasil, $upahTeratur, false);
        }

        $awal = SaldoPajakAwal::where('karyawan_id', $k->id)->where('tahun', $p->tahun)->first();
        $bulanMulai = $k->tanggal_masuk->year === $p->tahun ? $k->tanggal_masuk->month : 1;
        $sudah = (int) $lalu->sum('pph') + (int) $awal?->pph;
        $setahun = fn (int $t) => $this->pph->masaTerakhir($status, $bruto + $t + (int) $lalu->sum('bruto_pajak') + (int) $awal?->bruto, $p->bulan - $bulanMulai + 1, $iuran + (int) $lalu->sum('iuran_pensiun') + (int) $awal?->iuran_pensiun,
            $zakat + (int) $lalu->sum('zakat') + (int) $awal?->zakat, $sudah, $k->pajak_disetahunkan, $k->tanggal_masuk->year === $p->tahun ? $k->neto_sebelumnya : 0, $k->tanggal_masuk->year === $p->tahun ? $k->pph_sebelumnya : 0);
        if ($naik) {
            $hasil['tunjangan'] = $this->pph->rapikan(fn ($t) => $setahun($t)['pph_masa_ini']);
        }
        $h = $setahun($hasil['tunjangan']);
        $bulanAda = $lalu->pluck('bulan')->merge($awal ? range(1, $awal->bulan_terakhir) : [])->unique()->count() + 1;
        if ($bulanAda < $p->bulan - $bulanMulai + 1) {
            $hasil['ingat'][] = 'Pajak setahun dihitung dari '.$bulanAda.' bulan saja. Isi saldo pajak awal untuk bulan sebelum aplikasi dipakai';
        }

        return $this->ditanggung($k, [...$hasil, 'pph' => $h['pph_masa_ini'], 'terakhir' => true, 'rinci' => ['cara' => 'Masa pajak terakhir', ...$h]], $upahTeratur, false, (int) $lalu->sum('pph_dtp') + (int) $awal?->pph_dtp);
    }

    /** Tunjangan pajak bila dalam bulan yang sama sudah ada pembayaran lain. */
    private function grossUp(string $status, int $brutoTotal, int $pphBulan): int
    {
        if ($pphBulan === 0) {
            return $this->pph->grossUpBulanan($status, $brutoTotal);
        }
        $bawah = 0;
        foreach ($this->aturan->ambil('ter')[$this->pph->kategoriTer($status)] as [$atas, $tarif]) {
            $total = ($brutoTotal - $pphBulan) / (1 - $tarif / 100);
            if ($total > $bawah && ($atas === null || $total <= $atas)) {
                return max(0, (int) floor($total) - $brutoTotal);
            }
            $bawah = $atas;
        }

        return 0;
    }

    /** PPh 21 ditanggung pemerintah: pajak tetap dilaporkan tetapi dibayarkan tunai ke karyawan. */
    private function ditanggung(Karyawan $k, array $h, int $upah, bool $harian, int $dtpLalu = 0): array
    {
        if (! $k->dtp || ! $this->aturan->ada('dtp')) {
            return $h;
        }
        $d = $this->aturan->ambil('dtp');
        if (! ($d['aktif'] ?? false) || ! in_array($k->perusahaan->sektor_dtp, $d['sektor'], true)) {
            return $h;
        }
        if ($upah > ($harian ? $d['batas_harian'] : $d['batas_bulanan'])) {
            $h['ingat'][] = 'Ditandai PPh 21 DTP, tetapi upahnya melewati batas. Pajak tetap dipotong';

            return $h;
        }
        if ($h['pph'] < 0) {
            // Kelebihan potong yang dulu ditanggung pemerintah tidak dikembalikan ke karyawan.
            $h['pph'] = min(0, $h['pph'] + $dtpLalu);
            $h['dtp'] = 0;

            return $h;
        }
        $h['dtp'] = $h['pph'];

        return $h;
    }

    private function bungkus(Karyawan $k, array $r, array $pajak, int $bruto, int $iuran, int $zakat, array $ingat, array $pakai, array $kehadiran = []): array
    {
        if ($pajak['tunjangan'] > 0) {
            $r[] = ['kode' => 'TUNJ_PPH', 'nama' => $k->metode_pajak === 'gross_up' ? 'Tunjangan PPh 21' : 'PPh 21 ditanggung perusahaan', 'jenis' => 'pendapatan', 'nominal' => $pajak['tunjangan'], 'kena_pajak' => true];
        }
        if ($pajak['pph'] !== 0) {
            $r[] = ['kode' => 'PPH21', 'nama' => $pajak['pph'] < 0 ? 'Kelebihan PPh 21 dikembalikan' : 'PPh 21', 'jenis' => $pajak['pph'] < 0 ? 'pendapatan' : 'potongan', 'nominal' => abs($pajak['pph']), 'kena_pajak' => false, 'keterangan' => $pajak['tarif'] ? 'TER '.angka($pajak['tarif']).'%' : null];
        }
        if ($pajak['dtp'] > 0) {
            $r[] = ['kode' => 'PPH_DTP', 'nama' => 'PPh 21 ditanggung pemerintah', 'jenis' => 'pendapatan', 'nominal' => $pajak['dtp'], 'kena_pajak' => false];
        }
        $jml = fn (string $j) => array_sum(array_map(fn ($x) => $x['jenis'] === $j ? $x['nominal'] : 0, $r));
        $bersih = $jml('pendapatan') - $jml('potongan');
        if ($bersih < 0) {
            $ingat[] = 'Gaji bersih minus '.rp(abs($bersih));
        }
        if (! $k->rekening) {
            $ingat[] = 'Nomor rekening belum diisi';
        }
        if (! $k->nik_ktp && ! $k->npwp) {
            $ingat[] = 'NIK atau NPWP belum diisi';
        }
        $sebelum = SlipGaji::whereHas('periodeGaji', fn ($q) => $q->where('jenis', $this->periode->jenis)->where('simulasi', false)->whereIn('status', self::PASTI)->where('selesai', '<', $this->periode->mulai->toDateString()))->where('karyawan_id', $k->id)->latest('id')->first();
        $ambang = (int) Pengaturan::ambil('ambang_perubahan_gaji');
        if ($sebelum && $sebelum->bersih > 0 && $this->periode->jenis === 'gaji' && abs($bersih - $sebelum->bersih) / $sebelum->bersih * 100 > $ambang) {
            $ingat[] = 'Gaji bersih berubah '.angka(($bersih - $sebelum->bersih) / $sebelum->bersih * 100, 0).'% dari periode lalu';
        }

        return ['rincian' => $r, 'slip' => [
            'status_ptkp' => $k->status_ptkp, 'metode_pajak' => $k->metode_pajak, ...$kehadiran, 'pendapatan' => $jml('pendapatan'), 'potongan' => $jml('potongan'), 'bruto_pajak' => $bruto + $pajak['tunjangan'], 'iuran_pensiun' => $iuran, 'zakat' => $zakat,
            'pph' => $pajak['pph'], 'pph_dtp' => $pajak['dtp'], 'tunjangan_pajak' => $pajak['tunjangan'], 'tarif_ter' => $pajak['tarif'], 'masa_terakhir' => $pajak['terakhir'], 'bersih' => $bersih,
            'biaya_perusahaan' => $jml('pendapatan') + $jml('perusahaan') - $pajak['dtp'] - ($pajak['pph'] < 0 ? abs($pajak['pph']) : 0), 'ditahan' => $k->tahan_gaji, 'hitungan' => ['pajak' => $pajak['rinci'], 'pakai' => array_filter($pakai)], 'peringatan' => $ingat ?: null]];
    }

    // ---- Alur status ----

    public static function ajukan(PeriodeGaji $p, User $u): void
    {
        self::harus($p, 'dihitung', 'Hitung gaji dulu sebelum diajukan.');
        if ($p->simulasi) {
            throw ValidationException::withMessages(['status' => 'Periode simulasi tidak bisa diajukan atau dibayar.']);
        }
        $p->update(['status' => 'diajukan', 'diajukan_oleh' => $u->id]);
        Pemberitahuan::kePengelola('gaji_setujui', "Gaji {$p->nama} menunggu persetujuan", rp($p->slipGaji()->sum('bersih')).' untuk '.$p->slipGaji()->count().' karyawan', "/gaji/{$p->id}", $p->perusahaan_id);
    }

    public static function setujui(PeriodeGaji $p, User $u): void
    {
        self::harus($p, 'diajukan', 'Periode ini belum diajukan.');
        if (Pengaturan::nyala('gaji_dua_orang') && $p->diajukan_oleh === $u->id) {
            throw ValidationException::withMessages(['status' => 'Gaji harus disetujui orang lain, bukan yang mengajukan.']);
        }
        DB::transaction(function () use ($p, $u) {
            foreach ($p->slipGaji()->get() as $s) {
                foreach ($s->hitungan['pakai'] ?? [] as $tabel => $id) {
                    DB::table($tabel)->whereIn('id', $id)->whereNull('periode_gaji_id')->update(['periode_gaji_id' => $p->id]);
                }
                self::angsuranLunas($s->hitungan['pakai']['angsuran'] ?? []);
            }
            $p->update(['status' => 'disetujui', 'disetujui_oleh' => $u->id, 'disetujui_pada' => now()]);
        });
        Otomasi::picu('gaji.disetujui', ['periode_id' => $p->id, 'nama' => $p->nama]);
    }

    private static function angsuranLunas(array $id): void
    {
        foreach (Angsuran::with('pinjaman')->whereIn('id', $id)->where('status', 'belum')->get() as $a) {
            $a->update(['status' => 'dibayar']);
            $sisa = max(0, $a->pinjaman->sisa - $a->jumlah);
            $a->pinjaman->update(['sisa' => $sisa, 'status' => $sisa === 0 ? 'lunas' : 'berjalan']);
        }
    }

    /** Kembali ke draf. Yang sudah dibayar tidak bisa dibatalkan, hanya dikoreksi lewat rapel. */
    public static function kembalikan(PeriodeGaji $p): void
    {
        if (! in_array($p->status, ['dihitung', 'diajukan', 'disetujui'], true)) {
            throw ValidationException::withMessages(['status' => $p->status === 'dibayar' ? 'Gaji yang sudah dibayar tidak bisa dibuka lagi. Buat rapel atau potongan di periode berikutnya.' : 'Periode ini masih draf.']);
        }
        $lanjut = PeriodeGaji::where('perusahaan_id', $p->perusahaan_id)->where('id', '!=', $p->id)->where('tahun', $p->tahun)->where('bulan', '>', $p->bulan)->whereIn('status', self::PASTI)->exists();
        if ($p->status === 'disetujui' && $lanjut) {
            throw ValidationException::withMessages(['status' => 'Bulan setelahnya sudah disetujui, jadi angka pajak bulan ini tidak boleh berubah.']);
        }
        DB::transaction(function () use ($p) {
            if ($p->status === 'disetujui') {
                foreach (Angsuran::with('pinjaman')->where('periode_gaji_id', $p->id)->where('status', 'dibayar')->get() as $a) {
                    $a->update(['status' => 'belum']);
                    $a->pinjaman->update(['sisa' => $a->pinjaman->sisa + $a->jumlah, 'status' => 'berjalan']);
                }
                foreach (['angsuran', 'klaim', 'gaji_di_muka', 'penghasilan_lain', 'natura', 'hasil_borongan'] as $t) {
                    DB::table($t)->where('periode_gaji_id', $p->id)->update(['periode_gaji_id' => null]);
                }
            }
            $p->update(['status' => 'draf', 'diajukan_oleh' => null, 'disetujui_oleh' => null, 'disetujui_pada' => null, 'terbit' => false]);
        });
    }

    /** Hanya mencatat bahwa transfer sudah dilakukan di bank. Aplikasi tidak pernah memindahkan uang. */
    public static function tandaiDibayar(PeriodeGaji $p, User $u, string $bukti): void
    {
        self::harus($p, 'disetujui', 'Gaji harus disetujui dulu.');
        if (config('app.demo')) {
            throw ValidationException::withMessages(['status' => 'Aplikasi sedang dalam mode contoh, jadi gaji tidak bisa ditandai sudah dibayar. Matikan APP_DEMO untuk memakai data sungguhan.']);
        }
        if ($p->simulasi) {
            throw ValidationException::withMessages(['status' => 'Periode simulasi tidak bisa ditandai dibayar.']);
        }
        if (blank($bukti)) {
            throw ValidationException::withMessages(['bukti_bayar' => 'Isi nomor referensi atau nama berkas bukti transfer.']);
        }
        DB::transaction(function () use ($p, $u, $bukti) {
            $p->update(['status' => 'dibayar', 'dibayar_pada' => now(), 'dibayar_oleh' => $u->id, 'bukti_bayar' => $bukti, 'terbit' => true]);
            $p->slipGaji()->where('ditahan', false)->update(['status_bayar' => 'dibayar']);
            $p->slipGaji()->where('ditahan', true)->update(['status_bayar' => 'ditahan']);
        });
        Audit::tulis('ditandai dibayar', 'periode_gaji', $p->id, null, ['bukti' => $bukti]);
        self::kabariSlip($p);
        Otomasi::picu('gaji.dibayar', ['periode_id' => $p->id, 'nama' => $p->nama]);
    }

    public static function kabariSlip(PeriodeGaji $p): void
    {
        foreach ($p->slipGaji()->with('karyawan')->where('ditahan', false)->get() as $s) {
            Pemberitahuan::kirim($s->karyawan, "Slip {$p->nama} sudah bisa dilihat", null, "/saya/slip/{$s->id}", true);
        }
    }

    private static function harus(PeriodeGaji $p, string $status, string $pesan): void
    {
        $p->refresh();
        if ($p->status !== $status) {
            throw ValidationException::withMessages(['status' => $pesan]);
        }
    }

    /** Selisih gaji pokok yang berlaku mundur, dicatat sebagai rapel. */
    public static function buatRapel(Karyawan $k, int $gajiLama, int $gajiBaru, CarbonInterface $berlaku): ?PenghasilanLain
    {
        $periode = PeriodeGaji::where('perusahaan_id', $k->perusahaan_id)->where('jenis', 'gaji')->where('simulasi', false)->whereIn('status', self::PASTI)->where('mulai', '>=', $berlaku->copy()->startOfMonth()->toDateString())
            ->whereHas('slipGaji', fn ($q) => $q->where('karyawan_id', $k->id))->count();
        $selisih = ($gajiBaru - $gajiLama) * $periode;
        if ($selisih === 0) {
            return null;
        }

        return PenghasilanLain::create(['karyawan_id' => $k->id, 'jenis' => $selisih > 0 ? 'rapel' : 'potongan', 'nama' => $selisih > 0 ? 'Rapel gaji' : 'Koreksi gaji', 'nominal' => abs($selisih), 'kena_pajak' => true, 'tanggal' => today()->toDateString(),
            'keterangan' => "{$periode} periode sejak ".tgl($berlaku)]);
    }

    /** Selisih THR atau komponen lain tidak dihitung ulang; pinjaman dibuat jadwal angsurannya di sini. */
    public static function jadwalkanPinjaman(Pinjaman $x): void
    {
        $total = (int) round($x->jumlah * (1 + $x->bunga_persen / 100));
        $angsur = (int) ceil($total / max(1, $x->tenor));
        $sisa = $total;
        for ($i = 1; $i <= $x->tenor; $i++) {
            $n = min($angsur, $sisa);
            Angsuran::create(['pinjaman_id' => $x->id, 'ke' => $i, 'jatuh_tempo' => $x->mulai_potong->copy()->addMonthsNoOverflow($i - 1)->toDateString(), 'jumlah' => $n]);
            $sisa -= $n;
        }
        $x->update(['angsuran' => $angsur, 'sisa' => $total, 'status' => 'berjalan', 'dicairkan_pada' => today()->toDateString()]);
    }
}
