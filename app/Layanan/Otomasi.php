<?php

namespace App\Layanan;

use App\Jobs\KirimWebhook;
use App\Models\Karyawan;
use App\Models\Otomasi as Aturan;
use App\Models\Tiket;
use App\Models\Tugas;
use App\Models\Webhook;

/** Aturan "bila terjadi X, lakukan Y" dan pengiriman webhook. */
class Otomasi
{
    public const PEMICU = [
        'karyawan.masuk' => 'Karyawan baru ditambahkan', 'karyawan.keluar' => 'Karyawan keluar', 'pengajuan.disetujui' => 'Pengajuan disetujui', 'pengajuan.ditolak' => 'Pengajuan ditolak',
        'absen.telat' => 'Karyawan absen terlambat', 'kontrak.segera_habis' => 'Kontrak segera habis', 'percobaan.segera_habis' => 'Masa percobaan segera habis', 'dokumen.kedaluwarsa' => 'Dokumen segera kedaluwarsa', 'lamaran.masuk' => 'Lamaran baru masuk',
        'gaji.disetujui' => 'Gaji disetujui', 'gaji.dibayar' => 'Gaji ditandai dibayar', 'tiket.baru' => 'Tiket HR baru',
    ];

    public const AKSI = ['kabari_karyawan' => 'Kabari karyawan', 'kabari_atasan' => 'Kabari atasannya', 'kabari_hr' => 'Kabari tim HR', 'buat_tugas' => 'Buat tugas untuk atasan', 'buat_tiket' => 'Buat tiket HR'];

    private static int $kedalaman = 0;

    public static function picu(string $peristiwa, array $data): void
    {
        foreach (Webhook::where('aktif', true)->get() as $w) {
            if (in_array($peristiwa, $w->peristiwa, true) || in_array('*', $w->peristiwa, true)) {
                KirimWebhook::dispatch($w->id, $peristiwa, $data)->afterCommit();
            }
        }
        if (self::$kedalaman > 0) {
            return; // aksi otomasi tidak memicu otomasi lain
        }
        self::$kedalaman++;
        try {
            foreach (Aturan::where('aktif', true)->where('pemicu', $peristiwa)->get() as $a) {
                if (self::cocok($a->syarat ?? [], $data)) {
                    foreach ($a->aksi as $aksi) {
                        self::lakukan($aksi, $data);
                    }
                    $a->forceFill(['terakhir_jalan' => now(), 'jumlah_jalan' => $a->jumlah_jalan + 1])->saveQuietly();
                }
            }
        } finally {
            self::$kedalaman--;
        }
    }

    private static function cocok(array $syarat, array $data): bool
    {
        foreach ($syarat as $s) {
            $nilai = data_get($data, $s['kolom'] ?? '');
            $lawan = $s['nilai'] ?? null;
            $ya = match ($s['tanda'] ?? 'sama') {
                'sama' => (string) $nilai === (string) $lawan, 'tidak_sama' => (string) $nilai !== (string) $lawan, 'lebih' => (float) $nilai > (float) $lawan, 'kurang' => (float) $nilai < (float) $lawan, 'memuat' => str_contains(mb_strtolower((string) $nilai), mb_strtolower((string) $lawan)), default => false
            };
            if (! $ya) {
                return false;
            }
        }

        return true;
    }

    private static function lakukan(array $aksi, array $data): void
    {
        $k = isset($data['karyawan_id']) ? Karyawan::find($data['karyawan_id']) : null;
        $pesan = preg_replace_callback('/\{(\w+)\}/', fn ($m) => (string) ($m[1] === 'nama' && $k ? $k->nama : ($data[$m[1]] ?? '')), $aksi['pesan'] ?? 'Ada kabar baru');
        match ($aksi['jenis'] ?? '') {
            'kabari_karyawan' => Pemberitahuan::kirim($k, $pesan, null, null, true),
            'kabari_atasan' => Pemberitahuan::kirim($k?->atasan, $pesan, null, $k ? "/karyawan/{$k->id}" : null, true),
            'kabari_hr' => Pemberitahuan::kePengelola('karyawan', $pesan, null, $k ? "/karyawan/{$k->id}" : null, $k?->perusahaan_id),
            'buat_tugas' => $k?->atasan_id ? Tugas::create(['judul' => $pesan, 'karyawan_id' => $k->atasan_id, 'tenggat' => today()->addDays((int) ($aksi['hari'] ?? 3))->toDateString()]) : null,
            'buat_tiket' => $k ? Tiket::create(['karyawan_id' => $k->id, 'nomor' => TugasHarian::nomorTiket(), 'kategori' => 'Otomatis', 'judul' => $pesan, 'isi' => $pesan]) : null,
            default => null,
        };
    }
}
