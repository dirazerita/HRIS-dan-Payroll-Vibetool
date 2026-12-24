<?php

namespace App\Layanan;

use App\Models\Cuti;
use App\Models\JenisCuti;
use App\Models\Karyawan;
use App\Models\MutasiCuti;
use App\Models\TanggalBlokirCuti;
use App\Penggajian\HakKaryawan;
use App\Penggajian\Regulasi;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

class PengelolaCuti
{
    public static function hitungHari(Karyawan $k, JenisCuti $jenis, CarbonInterface $mulai, CarbonInterface $selesai, bool $setengah = false): float
    {
        if ($setengah) {
            return 0.5;
        }
        if ($jenis->hitung_kalender) {
            return (int) round($mulai->diffInDays($selesai)) + 1;
        }
        $n = 0;
        for ($d = Carbon::parse($mulai); $d->lte($selesai); $d->addDay()) {
            $j = Kehadiran::jadwal($k, $d);
            $n += $j['shift'] && ! $j['libur'] ? 1 : 0;
        }

        return $n;
    }

    /** @return array{hak:float,terpakai:float,menunggu:float,sisa:float} */
    public static function saldo(Karyawan $k, JenisCuti $jenis, ?int $tahun = null): array
    {
        $tahun ??= (int) now()->year;
        $m = MutasiCuti::where('karyawan_id', $k->id)->where('jenis_cuti_id', $jenis->id)->where('tahun', $tahun)->get();
        $hari = today()->toDateString();
        $hak = $m->where('jumlah', '>', 0)->filter(fn ($x) => ! $x->kedaluwarsa || $x->kedaluwarsa->toDateString() >= $hari)->sum('jumlah');
        $hangus = $m->where('jumlah', '>', 0)->filter(fn ($x) => $x->kedaluwarsa && $x->kedaluwarsa->toDateString() < $hari);
        $pakai = -$m->where('jumlah', '<', 0)->sum('jumlah');
        // Cuti yang dipakai sebelum saldo bawaan hangus mengurangi saldo bawaan dulu.
        foreach ($hangus as $h) {
            $sebelum = -$m->where('jumlah', '<', 0)->filter(fn ($x) => $x->tanggal->lte($h->kedaluwarsa))->sum('jumlah');
            $hak += min($h->jumlah, $sebelum);
        }
        $menunggu = (float) Cuti::where('karyawan_id', $k->id)->where('jenis_cuti_id', $jenis->id)->where('status', 'diajukan')->whereBetween('mulai', ["$tahun-01-01", "$tahun-12-31"])->sum('hari');

        return ['hak' => round($hak, 2), 'terpakai' => round($pakai, 2), 'menunggu' => $menunggu, 'sisa' => round($hak - $pakai - $menunggu, 2)];
    }

    /** Pemeriksaan sebelum pengajuan disimpan. Mengisi jumlah hari. */
    public static function periksa(Cuti $c): Cuti
    {
        $k = $c->karyawan ?? Karyawan::findOrFail($c->karyawan_id);
        $jenis = $c->jenisCuti ?? JenisCuti::findOrFail($c->jenis_cuti_id);
        $gagal = fn (string $pesan, string $kolom = 'mulai') => throw ValidationException::withMessages([$kolom => $pesan]);
        if ($c->selesai->lt($c->mulai)) {
            $gagal('Tanggal selesai harus sama atau setelah tanggal mulai.', 'selesai');
        }
        if ($c->setengah_hari && ! $c->mulai->isSameDay($c->selesai)) {
            $gagal('Cuti setengah hari hanya untuk satu tanggal.', 'selesai');
        }
        if ($jenis->jenis_kelamin && $k->jenis_kelamin && $jenis->jenis_kelamin !== $k->jenis_kelamin) {
            $gagal("{$jenis->nama} tidak berlaku untuk Anda.", 'jenis_cuti_id');
        }
        if ($jenis->min_bulan_kerja && HakKaryawan::bulanPenuh($k->tanggal_masuk, $c->mulai) < $jenis->min_bulan_kerja) {
            $gagal("{$jenis->nama} bisa diambil setelah {$jenis->min_bulan_kerja} bulan bekerja.", 'jenis_cuti_id');
        }
        if ($jenis->perlu_lampiran && ! $c->lampiran) {
            $gagal("{$jenis->nama} perlu lampiran, misalnya surat dokter.", 'lampiran');
        }
        $bentrok = Cuti::where('karyawan_id', $k->id)->whereIn('status', ['diajukan', 'disetujui'])->where('mulai', '<=', $c->selesai->toDateString())->where('selesai', '>=', $c->mulai->toDateString())->when($c->id, fn ($q) => $q->whereKeyNot($c->id))->first();
        if ($bentrok) {
            $gagal('Sudah ada pengajuan cuti pada '.tgl($bentrok->mulai).' sampai '.tgl($bentrok->selesai).'.');
        }
        $blokir = TanggalBlokirCuti::where('mulai', '<=', $c->selesai->toDateString())->where('selesai', '>=', $c->mulai->toDateString())->where(fn ($q) => $q->whereNull('departemen_id')->orWhere('departemen_id', $k->departemen_id))->first();
        if ($blokir && $jenis->potong_saldo) {
            $gagal('Cuti ditutup pada '.tgl($blokir->mulai).' sampai '.tgl($blokir->selesai).": {$blokir->alasan}.");
        }
        $c->hari = self::hitungHari($k, $jenis, $c->mulai, $c->selesai, (bool) $c->setengah_hari);
        if ($c->hari <= 0) {
            $gagal('Tanggal yang dipilih tidak memuat hari kerja.');
        }
        if ($jenis->maks_hari && $c->hari > $jenis->maks_hari) {
            $gagal("{$jenis->nama} paling lama {$jenis->maks_hari} hari per pengajuan.", 'selesai');
        }
        if ($jenis->potong_saldo) {
            $sisa = self::saldo($k, $jenis, $c->mulai->year)['sisa'];
            if ($c->hari > $sisa) {
                $gagal('Sisa '.mb_strtolower($jenis->nama).' tinggal '.angka($sisa).' hari, pengajuan ini '.angka($c->hari).' hari.');
            }
        }

        return $c;
    }

    /** Persen upah yang dibayar pada satu hari cuti, termasuk sakit panjang dan perpanjangan cuti melahirkan. */
    public static function persenUpah(Cuti $c, string $tgl): int
    {
        $jenis = $c->jenisCuti;
        if (! $jenis->berbayar) {
            return 0;
        }
        $bulan = (int) floor($c->mulai->diffInMonths(Carbon::parse($tgl)));
        if ($jenis->kode === 'SAKIT') {
            $r = Regulasi::pada($tgl)->ambil('cuti', 'upah_sakit');

            return (int) $r[min(count($r) - 1, intdiv($bulan, 4))];
        }
        if ($jenis->kode === 'MELAHIRKAN') {
            return $bulan >= 4 ? 75 : 100; // UU 27/2026 Pasal 123: bulan ke-5 dan ke-6 75%
        }

        return (int) $jenis->persen_upah;
    }

    /** Memberi jatah tahun berjalan. Aman dijalankan berulang. */
    public static function berikanJatah(int $tahun, ?Karyawan $hanya = null): int
    {
        $n = 0;
        $jenisSemua = JenisCuti::where('aktif', true)->where('potong_saldo', true)->where('jatah', '>', 0)->get();
        foreach (($hanya ? collect([$hanya]) : Karyawan::where('status', 'aktif')->get()) as $k) {
            foreach ($jenisSemua as $j) {
                if ($j->jenis_kelamin && $j->jenis_kelamin !== $k->jenis_kelamin) {
                    continue;
                }
                $n += $j->akrual === 'bulanan' ? self::jatahBulanan($k, $j, $tahun) : self::jatahTahunan($k, $j, $tahun);
            }
        }

        return $n;
    }

    private static function jatahTahunan(Karyawan $k, JenisCuti $j, int $tahun): int
    {
        $berhak = Carbon::parse($k->tanggal_masuk)->addMonths($j->min_bulan_kerja);
        if ($berhak->gt(today()) || $berhak->year > $tahun || MutasiCuti::where(['karyawan_id' => $k->id, 'jenis_cuti_id' => $j->id, 'tahun' => $tahun, 'jenis' => 'jatah'])->exists()) {
            return 0;
        }
        MutasiCuti::create(['karyawan_id' => $k->id, 'jenis_cuti_id' => $j->id, 'tahun' => $tahun, 'jenis' => 'jatah', 'jumlah' => $j->jatah, 'tanggal' => max("$tahun-01-01", $berhak->toDateString()), 'keterangan' => "Jatah {$tahun}"]);

        return 1;
    }

    private static function jatahBulanan(Karyawan $k, JenisCuti $j, int $tahun): int
    {
        $n = 0;
        for ($b = 1; $b <= 12; $b++) {
            $akhir = Carbon::create($tahun, $b, 1)->endOfMonth()->startOfDay();
            if ($akhir->gt(today()) || $k->tanggal_masuk->copy()->addMonths(max(1, $j->min_bulan_kerja))->gt($akhir->copy()->addDay())) {
                continue;
            }
            $m = MutasiCuti::firstOrCreate(['karyawan_id' => $k->id, 'jenis_cuti_id' => $j->id, 'tahun' => $tahun, 'jenis' => 'akrual', 'tanggal' => $akhir->toDateString()], ['jumlah' => round($j->jatah / 12, 2), 'keterangan' => 'Akrual '.tgl($akhir, 'MMMM YYYY')]);
            $n += $m->wasRecentlyCreated ? 1 : 0;
        }

        return $n;
    }

    /** Pindahkan sisa tahun lalu sampai batas bawaannya. */
    public static function tutupTahun(int $tahun): int
    {
        $n = 0;
        foreach (JenisCuti::where('potong_saldo', true)->where('maks_bawa', '>', 0)->get() as $j) {
            foreach (Karyawan::where('status', 'aktif')->get() as $k) {
                $bawa = min(self::saldo($k, $j, $tahun)['sisa'], $j->maks_bawa);
                if ($bawa <= 0 || MutasiCuti::where(['karyawan_id' => $k->id, 'jenis_cuti_id' => $j->id, 'tahun' => $tahun + 1, 'jenis' => 'bawaan'])->exists()) {
                    continue;
                }
                MutasiCuti::create(['karyawan_id' => $k->id, 'jenis_cuti_id' => $j->id, 'tahun' => $tahun + 1, 'jenis' => 'bawaan', 'jumlah' => $bawa, 'tanggal' => ($tahun + 1).'-01-01',
                    'kedaluwarsa' => $j->hangus_bulan ? Carbon::create($tahun + 1, 1, 1)->addMonths($j->hangus_bulan)->subDay()->toDateString() : null, 'keterangan' => "Sisa {$tahun}"]);
                $n++;
            }
        }

        return $n;
    }
}
