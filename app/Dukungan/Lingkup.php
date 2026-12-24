<?php

namespace App\Dukungan;

use App\Models\Karyawan;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Schema;

/** Batas data per pengguna: semua karyawan, tim sendiri, atau diri sendiri. */
class Lingkup
{
    private static array $kolom = [];

    private static array $bawahan = [];

    public static function terapkan(Builder $q, User $u): Builder
    {
        $tabel = $q->getModel()->getTable();
        $kolom = self::$kolom[$tabel] ??= Schema::getColumnListing($tabel);
        if ($tabel === 'karyawan') {
            return self::karyawan($q, $u);
        }
        if (in_array('karyawan_id', $kolom, true)) {
            if ($u->lingkup() === 'semua' && ! $u->perusahaan_akses) {
                return $q;
            }

            return $q->whereIn("$tabel.karyawan_id", self::karyawan(Karyawan::query(), $u)->select('karyawan.id'));
        }
        if (in_array('perusahaan_id', $kolom, true) && $u->perusahaan_akses) {
            return $q->where(fn ($w) => $w->whereIn("$tabel.perusahaan_id", $u->perusahaan_akses)->orWhereNull("$tabel.perusahaan_id"));
        }
        if ($tabel === 'perusahaan' && $u->perusahaan_akses) {
            return $q->whereIn('id', $u->perusahaan_akses);
        }

        return $q;
    }

    public static function karyawan(Builder $q, User $u): Builder
    {
        return match ($u->lingkup()) {
            'semua' => $u->perusahaan_akses ? $q->whereIn('karyawan.perusahaan_id', $u->perusahaan_akses) : $q,
            'tim' => $q->whereIn('karyawan.id', [...self::bawahan((int) $u->karyawan_id), (int) $u->karyawan_id]),
            default => $q->where('karyawan.id', (int) $u->karyawan_id),
        };
    }

    /** Semua bawahan langsung dan tidak langsung. */
    public static function bawahan(int $id): array
    {
        if (isset(self::$bawahan[$id])) {
            return self::$bawahan[$id];
        }
        $peta = Karyawan::query()->whereNotNull('atasan_id')->pluck('atasan_id', 'id')->all();
        $hasil = [];
        $antre = [$id];
        while ($antre) {
            $kini = array_shift($antre);
            foreach ($peta as $anak => $atasan) {
                if ((int) $atasan === $kini && $anak !== $id && ! isset($hasil[$anak])) {
                    $hasil[$anak] = true;
                    $antre[] = $anak;
                }
            }
        }

        return self::$bawahan[$id] = array_keys($hasil);
    }

    public static function segarkan(): void
    {
        self::$bawahan = [];
    }

    public static function boleh(User $u, int $karyawanId): bool
    {
        return self::karyawan(Karyawan::whereKey($karyawanId), $u)->exists();
    }
}
