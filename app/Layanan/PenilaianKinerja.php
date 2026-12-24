<?php

namespace App\Layanan;

use App\Models\HasilKinerja;
use App\Models\Karyawan;
use App\Models\KompetensiJabatan;
use App\Models\KompetensiKaryawan;
use App\Models\Kpi;
use App\Models\Penilaian;
use App\Models\SiklusKinerja;
use Illuminate\Validation\ValidationException;

class PenilaianKinerja
{
    private const BOBOT = ['atasan' => 60, 'rekan' => 20, 'bawahan' => 20, 'diri' => 0];

    public static function bagikan(SiklusKinerja $s): int
    {
        if (! in_array($s->status, ['disiapkan', 'berjalan'], true)) {
            throw ValidationException::withMessages(['status' => 'Siklus ini sudah lewat tahap penilaian.']);
        }
        $n = 0;
        $semua = Karyawan::where('status', 'aktif')->where('tanggal_masuk', '<=', $s->selesai->toDateString())->get();
        foreach ($semua as $k) {
            $penilai = [$k->id => 'diri'];
            if ($k->atasan_id) {
                $penilai[$k->atasan_id] = 'atasan';
            }
            if ($s->pakai_360) {
                foreach ($semua->where('atasan_id', $k->id)->take(3) as $b) {
                    $penilai[$b->id] ??= 'bawahan';
                }
                foreach ($semua->where('departemen_id', $k->departemen_id)->where('atasan_id', $k->atasan_id)->where('id', '!=', $k->id)->sortBy(fn ($r) => crc32($s->id.'-'.$k->id.'-'.$r->id))->take(2) as $r) {
                    $penilai[$r->id] ??= 'rekan';
                }
            }
            foreach ($penilai as $id => $peran) {
                $p = Penilaian::firstOrCreate(['siklus_kinerja_id' => $s->id, 'karyawan_id' => $k->id, 'penilai_id' => $id], ['peran_penilai' => $peran]);
                $n += $p->wasRecentlyCreated ? 1 : 0;
            }
        }
        $s->update(['status' => 'berjalan']);
        foreach (Penilaian::where('siklus_kinerja_id', $s->id)->where('status', 'menunggu')->distinct()->pluck('penilai_id') as $id) {
            Pemberitahuan::kirim(Karyawan::find($id), "Penilaian {$s->nama} menunggu diisi", 'Isi sebelum '.tgl($s->selesai), '/saya/penilaian');
        }

        return $n;
    }

    /** Skor KPI 0 sampai 120, dibobot. */
    public static function skorKpi(int $karyawanId, int $siklusId): ?float
    {
        $kpi = Kpi::where('karyawan_id', $karyawanId)->where('siklus_kinerja_id', $siklusId)->get();
        $bobot = $kpi->sum('bobot');
        if ($bobot <= 0) {
            return null;
        }

        return round($kpi->sum(fn ($x) => self::capaian($x) * $x->bobot) / $bobot, 2);
    }

    public static function capaian(Kpi $x): float
    {
        if ($x->arah === 'turun') {
            return $x->realisasi <= 0 ? ($x->target <= 0 ? 100 : 120) : min(120, max(0, $x->target / $x->realisasi * 100));
        }

        return $x->target <= 0 ? 0 : min(120, max(0, $x->realisasi / $x->target * 100));
    }

    public static function skorKompetensi(Karyawan $k): ?float
    {
        $butuh = KompetensiJabatan::where('jabatan_id', $k->jabatan_id)->pluck('tingkat', 'kompetensi_id');
        if ($butuh->isEmpty()) {
            return null;
        }
        $punya = KompetensiKaryawan::where('karyawan_id', $k->id)->pluck('tingkat', 'kompetensi_id');

        return round($butuh->map(fn ($t, $id) => min(1, ($punya[$id] ?? 0) / max(1, $t)) * 100)->avg(), 2);
    }

    public static function skorPerilaku(int $karyawanId, int $siklusId): ?float
    {
        $p = Penilaian::where('siklus_kinerja_id', $siklusId)->where('karyawan_id', $karyawanId)->where('status', 'selesai')->whereNotNull('nilai')->get()->groupBy('peran_penilai');
        $jumlah = $bobot = 0;
        foreach (self::BOBOT as $peran => $b) {
            if ($b && isset($p[$peran])) {
                $jumlah += $p[$peran]->avg('nilai') * $b;
                $bobot += $b;
            }
        }
        if (! $bobot) {
            return isset($p['diri']) ? round($p['diri']->avg('nilai') * 20, 2) : null;
        }

        return round($jumlah / $bobot * 20, 2); // skala 1-5 menjadi 0-100
    }

    public static function hitung(SiklusKinerja $s): int
    {
        if (! in_array($s->status, ['berjalan', 'kalibrasi'], true)) {
            throw ValidationException::withMessages(['status' => 'Bagikan formulir penilaian dulu.']);
        }
        $n = 0;
        foreach (Karyawan::whereIn('id', Penilaian::where('siklus_kinerja_id', $s->id)->distinct()->pluck('karyawan_id'))->get() as $k) {
            $skor = ['kpi' => self::skorKpi($k->id, $s->id), 'kompetensi' => self::skorKompetensi($k), 'perilaku' => self::skorPerilaku($k->id, $s->id)];
            $jumlah = $bobot = 0;
            foreach ($skor as $j => $v) {
                if ($v !== null) { // bagian tanpa data tidak dianggap nol
                    $jumlah += $v * $s->{"bobot_$j"};
                    $bobot += $s->{"bobot_$j"};
                }
            }
            if (! $bobot) {
                continue;
            }
            $akhir = round($jumlah / $bobot, 2);
            $h = HasilKinerja::firstOrNew(['siklus_kinerja_id' => $s->id, 'karyawan_id' => $k->id]);
            $h->fill(['nilai_kpi' => $skor['kpi'], 'nilai_kompetensi' => $skor['kompetensi'], 'nilai_perilaku' => $skor['perilaku'], 'nilai_akhir' => $akhir, 'predikat' => self::predikat($h->nilai_kalibrasi ?: $akhir)])->save();
            $n++;
        }
        $s->update(['status' => 'kalibrasi']);

        return $n;
    }

    public static function predikat(float $n): string
    {
        return match (true) {
            $n >= 95 => 'Istimewa', $n >= 85 => 'Sangat baik', $n >= 70 => 'Baik', $n >= 55 => 'Cukup', default => 'Kurang'
        };
    }
}
