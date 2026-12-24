<?php

namespace App\Layanan;

use App\Models\Absensi;
use App\Models\CatatanAbsen;
use App\Models\Cuti;
use App\Models\HariLibur;
use App\Models\Jadwal;
use App\Models\Karyawan;
use App\Models\Lokasi;
use App\Models\Pengaturan;
use App\Models\Shift;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\IpUtils;

class Kehadiran
{
    private static array $shift = [];

    private static array $libur = [];

    public static function segarkan(): void
    {
        self::$shift = self::$libur = [];
    }

    /** @return array{shift:?Shift,libur:bool,nama_libur:?string,sumber:string} */
    public static function jadwal(Karyawan $k, CarbonInterface|string $tanggal, ?Jadwal $baris = null, bool $sudahDicari = false): array
    {
        $tgl = Carbon::parse($tanggal)->toDateString();
        $namaLibur = self::namaLibur($tgl, $k->perusahaan_id);
        $j = $baris ?? ($sudahDicari ? null : Jadwal::where('karyawan_id', $k->id)->where('tanggal', $tgl)->first());
        if ($j) {
            $s = $j->shift_id ? self::shift($j->shift_id) : null;

            return ['shift' => $s, 'libur' => $j->libur || ! $s, 'nama_libur' => $namaLibur, 'sumber' => 'jadwal'];
        }
        $hari = Carbon::parse($tgl)->dayOfWeekIso;
        $pola = $k->polaKerja;
        if ($pola) {
            $id = $pola->hari[$hari] ?? $pola->hari[(string) $hari] ?? null;
        } else {
            $id = $hari <= ($k->perusahaan?->pola_hari ?: 5) ? (self::shift(0)?->id) : null;
        }
        $s = $id ? self::shift((int) $id) : null;

        return ['shift' => $s, 'libur' => ! $s || $namaLibur !== null, 'nama_libur' => $namaLibur, 'sumber' => 'pola'];
    }

    /** id 0 = shift aktif pertama, dipakai bila karyawan belum punya pola kerja. */
    private static function shift(int $id): ?Shift
    {
        return self::$shift[$id] ??= $id ? Shift::find($id) : Shift::where('aktif', true)->orderBy('id')->first();
    }

    public static function namaLibur(string $tgl, ?int $perusahaanId = null): ?string
    {
        $thn = substr($tgl, 0, 4);
        self::$libur[$thn] ??= HariLibur::whereBetween('tanggal', ["$thn-01-01", "$thn-12-31"])->get()->groupBy(fn ($l) => $l->tanggal->toDateString());
        foreach (self::$libur[$thn][$tgl] ?? [] as $l) {
            if ($l->perusahaan_id === null || $l->perusahaan_id === $perusahaanId) {
                return $l->nama;
            }
        }

        return null;
    }

    public static function jenisHariLembur(Karyawan $k, string $tgl): string
    {
        $j = self::jadwal($k, $tgl);
        if (! $j['libur']) {
            return 'hari_kerja';
        }
        $pola = $k->polaKerja ? count(array_filter($k->polaKerja->hari)) : ($k->perusahaan?->pola_hari ?: 5);

        return $pola >= 6 ? 'libur_6_hari' : 'libur_5_hari';
    }

    private static function batasShift(Shift $s, string $tgl, string $zona): array
    {
        $masuk = Carbon::parse("$tgl {$s->masuk}", $zona)->setTimezone(config('app.timezone'));
        $pulang = Carbon::parse("$tgl {$s->pulang}", $zona)->setTimezone(config('app.timezone'));
        if ($s->lintas_hari || $pulang->lte($masuk)) {
            $pulang->addDay();
        }

        return [$masuk, $pulang];
    }

    /**
     * Satu ketukan absen dari HP, kios, mesin, atau antrean luring.
     *
     * @param  array{sumber?:string,lintang?:float|null,bujur?:float|null,akurasi?:float|null,palsu?:bool,foto?:string|null,luring?:bool,mode?:string,skor_wajah?:float|null,ip?:string|null,kunci_unik?:string|null,mesin_absen_id?:int|null,mentah?:array|null}  $o
     */
    public static function catat(Karyawan $k, string $jenis, CarbonInterface $waktu, array $o = []): Absensi
    {
        if (! in_array($jenis, ['masuk', 'pulang', 'otomatis'], true)) {
            throw ValidationException::withMessages(['jenis' => 'Jenis absen tidak dikenal.']);
        }
        if ($k->status !== 'aktif') {
            throw ValidationException::withMessages(['karyawan' => 'Karyawan ini sudah tidak aktif.']);
        }

        return DB::transaction(function () use ($k, $jenis, $waktu, $o) {
            Karyawan::whereKey($k->id)->lockForUpdate()->first();
            $waktu = Carbon::parse($waktu)->setTimezone(config('app.timezone'));
            if (! empty($o['kunci_unik']) && CatatanAbsen::where('kunci_unik', $o['kunci_unik'])->exists()) {
                // Kiriman ulang dari antrean luring atau mesin: jangan dicatat dua kali.
                return Absensi::where('karyawan_id', $k->id)->whereIn('tanggal', [$waktu->toDateString(), $waktu->copy()->subDay()->toDateString()])->latest('tanggal')->firstOrFail();
            }
            $terbuka = Absensi::where('karyawan_id', $k->id)->whereNotNull('masuk')->whereNull('pulang')->where('masuk', '>=', $waktu->copy()->subHours(20))->where('masuk', '<=', $waktu)->latest('masuk')->first();
            if ($jenis === 'otomatis') {
                $jenis = $terbuka && $terbuka->masuk->diffInMinutes($waktu) >= 30 ? 'pulang' : 'masuk';
                if ($jenis === 'masuk' && $terbuka) {
                    self::simpanMentah($k, 'ulang', $waktu, $o);

                    return $terbuka; // tempelan jari berulang dalam 30 menit
                }
            }
            if ($jenis === 'pulang' && ! $terbuka) {
                $hariIni = Absensi::where('karyawan_id', $k->id)->where('tanggal', $waktu->toDateString())->first();
                throw ValidationException::withMessages(['jenis' => $hariIni?->pulang ? 'Anda sudah absen pulang pukul '.jam($hariIni->pulang).'.' : 'Belum ada absen masuk. Ajukan koreksi absen bila tadi terlewat.']);
            }
            if ($jenis === 'masuk' && $terbuka && $terbuka->tanggal->isSameDay($waktu)) {
                throw ValidationException::withMessages(['jenis' => 'Anda sudah absen masuk pukul '.jam($terbuka->masuk).'.']);
            }

            $lokasi = $k->lokasi;
            $tanda = [];
            $jarak = null;
            if (isset($o['lintang'], $o['bujur'])) {
                [$lokasi, $jarak] = self::lokasiTerdekat($k, (float) $o['lintang'], (float) $o['bujur']);
                if ($lokasi && $jarak !== null && $jarak > $lokasi->radius && ($o['mode'] ?? 'kantor') === 'kantor') {
                    $tanda[] = 'di_luar_radius';
                }
                if (($o['akurasi'] ?? 0) > (float) Pengaturan::ambil('absen_akurasi_maks')) {
                    $tanda[] = 'akurasi_buruk';
                }
            } elseif (in_array($o['sumber'] ?? 'web', ['web', 'android'], true)) {
                $tanda[] = 'tanpa_lokasi';
            }
            if (! empty($o['palsu'])) {
                $tanda[] = 'lokasi_palsu';
            }
            if (! empty($o['luring'])) {
                $tanda[] = 'luring';
            }
            $ipIzin = array_filter(array_map('trim', preg_split('/[\s,]+/', (string) $lokasi?->ip_izin)));
            if ($ipIzin && ! empty($o['ip']) && ($o['mode'] ?? 'kantor') === 'kantor' && ! IpUtils::checkIp($o['ip'], $ipIzin)) {
                $tanda[] = 'jaringan_lain';
            }
            if (Pengaturan::ambil('absen_wajah') !== 'mati' && in_array($o['sumber'] ?? 'web', ['web', 'android', 'kios'], true)) {
                if (! isset($o['skor_wajah'])) {
                    $tanda[] = $k->sidik_wajah ? 'wajah_tidak_diperiksa' : 'wajah_belum_didaftarkan';
                } elseif ($o['skor_wajah'] > (float) Pengaturan::ambil('ambang_wajah')) {
                    $tanda[] = 'wajah_tidak_cocok';
                }
            }
            if (Pengaturan::ambil('absen_lokasi') === 'tolak' && $keras = array_intersect($tanda, ['di_luar_radius', 'lokasi_palsu', 'tanpa_lokasi', 'jaringan_lain'])) {
                throw ValidationException::withMessages(['lokasi' => self::kalimatTanda(reset($keras), $jarak, $lokasi)]);
            }
            if (Pengaturan::ambil('absen_wajah') === 'tolak' && in_array('wajah_tidak_diperiksa', $tanda, true) && empty($o['luring'])) {
                throw ValidationException::withMessages(['wajah' => 'Wajah belum diperiksa. Muat ulang halaman lalu ulangi absen.']);
            }
            if (Pengaturan::ambil('absen_wajah') === 'tolak' && in_array('wajah_tidak_cocok', $tanda, true)) {
                throw ValidationException::withMessages(['wajah' => 'Wajah tidak cocok dengan data yang didaftarkan. Coba lagi di tempat yang lebih terang.']);
            }

            self::simpanMentah($k, $jenis, $waktu, $o);
            if ($jenis === 'masuk') {
                $tgl = self::tanggalKerja($k, $waktu);
                $a = Absensi::firstOrNew(['karyawan_id' => $k->id, 'tanggal' => $tgl]);
                if ($a->masuk) {
                    throw ValidationException::withMessages(['jenis' => 'Absen untuk '.tgl($tgl).' sudah lengkap.']);
                }
                $a->fill(['masuk' => $waktu, 'masuk_lintang' => $o['lintang'] ?? null, 'masuk_bujur' => $o['bujur'] ?? null, 'masuk_akurasi' => $o['akurasi'] ?? null, 'masuk_jarak' => $jarak,
                    'masuk_foto' => $o['foto'] ?? null, 'lokasi_id' => $lokasi?->id, 'metode' => $o['sumber'] ?? 'web', 'mode' => $o['mode'] ?? 'kantor', 'skor_wajah' => $o['skor_wajah'] ?? null]);
            } else {
                $a = $terbuka;
                $a->fill(['pulang' => $waktu, 'pulang_lintang' => $o['lintang'] ?? null, 'pulang_bujur' => $o['bujur'] ?? null, 'pulang_akurasi' => $o['akurasi'] ?? null, 'pulang_jarak' => $jarak, 'pulang_foto' => $o['foto'] ?? null]);
            }
            $a->tanda = array_values(array_unique([...($a->tanda ?? []), ...$tanda])) ?: null;
            self::hitung($a, $k);
            $a->save();

            return $a;
        });
    }

    public static function kalimatTanda(string $t, ?int $jarak = null, ?Lokasi $l = null): string
    {
        return match ($t) {
            'di_luar_radius' => 'Anda berada '.angka($jarak, 0).' meter dari '.($l?->nama ?? 'lokasi kerja').', di luar radius '.($l?->radius ?? '').' meter.',
            'lokasi_palsu' => 'HP memakai lokasi tiruan. Matikan aplikasi pengubah lokasi lalu coba lagi.',
            'tanpa_lokasi' => 'Lokasi belum terbaca. Izinkan akses lokasi untuk halaman ini lalu coba lagi.',
            'jaringan_lain' => 'Gunakan jaringan internet kantor untuk absen di lokasi ini.',
            'akurasi_buruk' => 'Titik lokasi kurang akurat.', 'luring' => 'Dicatat saat tidak ada internet.',
            'wajah_tidak_cocok' => 'Wajah tidak cocok.', 'wajah_tidak_diperiksa' => 'Wajah tidak diperiksa.', 'wajah_belum_didaftarkan' => 'Wajah belum didaftarkan.',
            'pulang_otomatis' => 'Jam pulang diisi otomatis dari jadwal.', 'koreksi' => 'Hasil koreksi yang disetujui.', default => str_replace('_', ' ', $t),
        };
    }

    private static function simpanMentah(Karyawan $k, string $jenis, CarbonInterface $waktu, array $o): void
    {
        CatatanAbsen::create(['karyawan_id' => $k->id, 'waktu' => $waktu, 'jenis' => $jenis, 'sumber' => $o['sumber'] ?? 'web', 'kunci_unik' => $o['kunci_unik'] ?? null, 'mesin_absen_id' => $o['mesin_absen_id'] ?? null,
            'lintang' => $o['lintang'] ?? null, 'bujur' => $o['bujur'] ?? null, 'luring' => ! empty($o['luring']), 'mentah' => $o['mentah'] ?? null]);
    }

    /** Masuk lewat tengah malam untuk shift malam kemarin tetap dihitung kemarin. */
    private static function tanggalKerja(Karyawan $k, CarbonInterface $waktu): string
    {
        $kemarin = $waktu->copy()->subDay()->toDateString();
        $j = self::jadwal($k, $kemarin);
        if ($j['shift'] && ! ($j['libur'] && $j['sumber'] === 'pola')) {
            [$m, $p] = self::batasShift($j['shift'], $kemarin, $k->lokasi?->zona ?? config('app.timezone'));
            if ($p->toDateString() > $kemarin && $waktu->lt($p) && ! Absensi::where('karyawan_id', $k->id)->where('tanggal', $kemarin)->whereNotNull('masuk')->exists()) {
                return $kemarin;
            }
        }

        return $waktu->toDateString();
    }

    public static function hitung(Absensi $a, ?Karyawan $k = null): Absensi
    {
        $k ??= $a->karyawan;
        $tgl = $a->tanggal->toDateString();
        $j = self::jadwal($k, $tgl);
        $a->shift_id = $j['shift']?->id;
        $a->telat_menit = $a->pulang_cepat_menit = $a->kerja_menit = $a->istirahat_menit = 0;
        if ($a->masuk && $j['shift'] && ! $j['libur'] && ! $k->polaKerja?->fleksibel) {
            [$m, $p] = self::batasShift($j['shift'], $tgl, $k->lokasi?->zona ?? config('app.timezone'));
            $telat = (int) floor($m->diffInMinutes($a->masuk, false));
            $a->telat_menit = $telat > $j['shift']->toleransi_menit ? $telat : 0;
            if ($a->pulang) {
                $a->pulang_cepat_menit = max(0, (int) floor($a->pulang->diffInMinutes($p, false)));
            }
        }
        if ($a->masuk && $a->pulang) {
            $total = (int) floor($a->masuk->diffInMinutes($a->pulang));
            $a->istirahat_menit = $total > 240 ? min($j['shift']?->istirahat_menit ?? 60, $total - 240) : 0;
            $a->kerja_menit = max(0, $total - $a->istirahat_menit);
        }
        $a->status = $a->masuk ? ($a->telat_menit > 0 ? 'telat' : 'hadir') : $a->status;

        return $a;
    }

    /** @return array{0:?Lokasi,1:?int} */
    public static function lokasiTerdekat(Karyawan $k, float $lintang, float $bujur): array
    {
        $terdekat = [null, null];
        foreach (Lokasi::where('perusahaan_id', $k->perusahaan_id)->where('aktif', true)->whereNotNull('lintang')->get() as $l) {
            $m = self::jarak($lintang, $bujur, $l->lintang, $l->bujur);
            if ($terdekat[1] === null || $m < $terdekat[1]) {
                $terdekat = [$l, $m];
            }
        }

        return $terdekat;
    }

    public static function jarak(float $a1, float $b1, float $a2, float $b2): int
    {
        $x = sin(deg2rad($a2 - $a1) / 2) ** 2 + cos(deg2rad($a1)) * cos(deg2rad($a2)) * sin(deg2rad($b2 - $b1) / 2) ** 2;

        return (int) round(2 * 6371000 * asin(min(1, sqrt($x))));
    }

    /**
     * Rekap satu karyawan pada rentang tanggal, dipakai laporan dan mesin gaji.
     * Hari yang belum lewat tidak dihitung alpa.
     */
    public static function rekap(Karyawan $k, CarbonInterface $mulai, CarbonInterface $selesai): array
    {
        $k->loadMissing(['polaKerja', 'perusahaan', 'lokasi']);
        $r = ['hari_kerja' => 0, 'hari_aktif' => 0, 'hadir' => 0, 'telat_kali' => 0, 'telat_menit' => 0, 'pulang_cepat_menit' => 0, 'kerja_menit' => 0, 'alpa' => 0, 'cuti' => 0.0, 'potong_cuti' => 0.0, 'tanpa_pulang' => 0, 'tunjangan_shift' => 0, 'harian' => []];
        $a1 = $mulai->toDateString();
        $a2 = $selesai->toDateString();
        $absen = Absensi::where('karyawan_id', $k->id)->whereBetween('tanggal', [$a1, $a2])->get()->keyBy(fn ($a) => $a->tanggal->toDateString());
        $jadwal = Jadwal::where('karyawan_id', $k->id)->whereBetween('tanggal', [$a1, $a2])->get()->keyBy(fn ($a) => $a->tanggal->toDateString());
        $cuti = Cuti::with('jenisCuti')->where('karyawan_id', $k->id)->where('status', 'disetujui')->where('mulai', '<=', $a2)->where('selesai', '>=', $a1)->get();
        for ($d = Carbon::parse($a1); $d->toDateString() <= $a2; $d->addDay()) {
            $tgl = $d->toDateString();
            $j = self::jadwal($k, $tgl, $jadwal[$tgl] ?? null, true);
            $kerja = $j['shift'] && ! $j['libur'];
            // Hari libur resmi pada hari kerja tetap dibayar, jadi tetap dihitung hari kerja.
            $dibayar = $kerja || ($j['shift'] && $j['nama_libur'] && $j['sumber'] === 'pola');
            $aktif = $k->tanggal_masuk->toDateString() <= $tgl && (! $k->tanggal_keluar || $k->tanggal_keluar->toDateString() >= $tgl);
            $r['hari_kerja'] += $dibayar ? 1 : 0;
            if (! $aktif) {
                $r['harian'][$tgl] = ['status' => 'di_luar_masa_kerja'];

                continue;
            }
            $r['hari_aktif'] += $dibayar ? 1 : 0;
            $a = $absen[$tgl] ?? null;
            $c = $cuti->first(fn ($c) => $c->mulai->toDateString() <= $tgl && $c->selesai->toDateString() >= $tgl);
            $status = $j['libur'] ? 'libur' : 'belum';
            if ($a?->masuk) {
                $r['hadir']++;
                $r['tunjangan_shift'] += (int) $j['shift']?->tunjangan;
                $r['telat_kali'] += $a->telat_menit > 0 ? 1 : 0;
                $r['telat_menit'] += $a->telat_menit;
                $r['pulang_cepat_menit'] += $a->pulang_cepat_menit;
                $r['kerja_menit'] += $a->kerja_menit;
                $r['tanpa_pulang'] += $a->pulang || $a->masuk->gt(now()->subHours(20)) ? 0 : 1;
                $status = $a->status;
            }
            if ($c && $kerja) {
                $bagian = $c->setengah_hari ? 0.5 : 1.0;
                $r['cuti'] += $bagian;
                $r['potong_cuti'] += $bagian * (100 - PengelolaCuti::persenUpah($c, $tgl)) / 100;
                $status = $a?->masuk ? $status : 'cuti';
            } elseif ($kerja && ! $a?->masuk && $tgl < today()->toDateString()) {
                $r['alpa']++;
                $status = 'alpa';
            }
            $r['harian'][$tgl] = ['status' => $status, 'shift' => $j['shift']?->nama, 'libur' => $j['nama_libur'], 'masuk' => $a?->masuk, 'pulang' => $a?->pulang, 'telat' => $a?->telat_menit ?? 0, 'kerja' => $a?->kerja_menit ?? 0, 'cuti' => $c?->jenisCuti?->nama, 'tanda' => $a?->tanda];
        }

        return $r;
    }

    /** Isi jam pulang dari jadwal untuk yang lupa absen pulang, ditandai supaya terlihat HR. */
    public static function pulangOtomatis(): int
    {
        $n = 0;
        foreach (Absensi::with('karyawan.lokasi', 'karyawan.polaKerja', 'karyawan.perusahaan')->whereNotNull('masuk')->whereNull('pulang')->where('masuk', '<', now()->subHours(20))->where('masuk', '>', now()->subDays(7))->get() as $a) {
            $j = self::jadwal($a->karyawan, $a->tanggal);
            if (! $j['shift']) {
                continue;
            }
            [, $p] = self::batasShift($j['shift'], $a->tanggal->toDateString(), $a->karyawan->lokasi?->zona ?? config('app.timezone'));
            if ($p->lte($a->masuk)) {
                continue;
            }
            $a->pulang = $p;
            $a->tanda = array_values(array_unique([...($a->tanda ?? []), 'pulang_otomatis']));
            self::hitung($a)->save();
            Pemberitahuan::kirim($a->karyawan, 'Absen pulang '.tgl($a->tanggal).' belum ada', 'Jam pulang diisi '.jam($p).' sesuai jadwal. Ajukan koreksi bila jamnya berbeda.', '/saya/ajukan/koreksi_absen');
            $n++;
        }

        return $n;
    }
}
