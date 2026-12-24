<?php

namespace App\Layanan;

use App\Models\Absensi;
use App\Models\Dasar;
use App\Models\Jadwal;
use App\Models\JenisCuti;
use App\Models\Lamaran;
use App\Models\MutasiCuti;
use App\Models\Pelamar;
use App\Penggajian\Lembur as HitungLembur;
use App\Penggajian\MesinGaji;
use App\Penggajian\Regulasi;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/** Akibat nyata sesudah sebuah pengajuan disetujui penuh. */
class SetelahDisetujui
{
    /** Data diri yang boleh diubah karyawan lewat pengajuan. */
    public const DATA_DIRI = ['panggilan', 'email', 'telepon', 'tempat_lahir', 'tanggal_lahir', 'agama', 'golongan_darah', 'status_nikah', 'alamat_ktp', 'alamat_domisili', 'nik_ktp', 'npwp', 'no_kk', 'bank', 'rekening', 'rekening_nama', 'kontak_darurat', 'kontak_darurat_telepon', 'kontak_darurat_hubungan'];

    public static function jalankan(string $jenis, Dasar $o): void
    {
        match ($jenis) {
            'cuti' => self::cuti($o),
            'koreksi_absen' => self::koreksi($o),
            'lembur' => self::lembur($o),
            'tukar_shift' => self::tukar($o),
            'klaim' => $o->update(['disetujui' => $o->disetujui ?: $o->jumlah]),
            'pinjaman' => MesinGaji::jadwalkanPinjaman($o),
            'perubahan_data' => $o->karyawan->update(array_intersect_key($o->perubahan, array_flip(self::DATA_DIRI))),
            'pengunduran_diri' => self::mundur($o),
            'minat_internal' => self::minat($o),
            'tukar_hadiah' => $o->hadiah->stok > 0 ? $o->hadiah->decrement('stok') : null,
            default => null,
        };
    }

    private static function cuti(Dasar $o): void
    {
        if ($o->jenisCuti->potong_saldo) {
            MutasiCuti::create(['karyawan_id' => $o->karyawan_id, 'jenis_cuti_id' => $o->jenis_cuti_id, 'tahun' => $o->mulai->year, 'jenis' => 'pakai', 'jumlah' => -$o->hari, 'tanggal' => $o->mulai->toDateString(), 'keterangan' => 'Cuti '.tgl($o->mulai), 'cuti_id' => $o->id]);
        }
    }

    private static function koreksi(Dasar $o): void
    {
        $k = $o->karyawan;
        $a = Absensi::firstOrNew(['karyawan_id' => $k->id, 'tanggal' => $o->tanggal->toDateString()]);
        $zona = $k->lokasi?->zona ?? config('app.timezone');
        $waktu = fn (string $j) => Carbon::parse($o->tanggal->toDateString().' '.$j, $zona)->setTimezone(config('app.timezone'));
        if ($o->masuk) {
            $a->masuk = $waktu($o->masuk);
        }
        if ($o->pulang) {
            $a->pulang = $waktu($o->pulang);
            if ($a->masuk && $a->pulang->lte($a->masuk)) {
                $a->pulang = $a->pulang->addDay();
            }
        }
        $a->metode ??= 'koreksi';
        $a->tanda = array_values(array_unique([...array_diff($a->tanda ?? [], ['pulang_otomatis']), 'koreksi']));
        Kehadiran::hitung($a, $k)->save();
    }

    private static function lembur(Dasar $o): void
    {
        $k = $o->karyawan;
        $o->jenis_hari = Kehadiran::jenisHariLembur($k, $o->tanggal->toDateString());
        $hitung = new HitungLembur(Regulasi::pada($o->tanggal));
        if ($o->kompensasi === 'cuti') {
            $jenis = JenisCuti::where('kode', 'PENGGANTI')->first();
            if ($jenis) {
                MutasiCuti::create(['karyawan_id' => $k->id, 'jenis_cuti_id' => $jenis->id, 'tahun' => $o->tanggal->year, 'jenis' => 'pengganti', 'jumlah' => round($o->jam / 8, 2), 'tanggal' => $o->tanggal->toDateString(),
                    'kedaluwarsa' => $o->tanggal->copy()->addMonths(3)->toDateString(), 'keterangan' => 'Pengganti lembur '.tgl($o->tanggal)]);
            }
        } else {
            $o->upah = $hitung->hitung($o->jam, $o->jenis_hari, $k->gaji_pokok ?: $k->upah_harian * 25);
        }
        $o->save();
    }

    private static function tukar(Dasar $o): void
    {
        $a = Kehadiran::jadwal($o->karyawan, $o->tanggal);
        $b = Kehadiran::jadwal($o->dengan, $o->tanggal_ganti);
        $pasang = fn ($id, $tgl, $j) => Jadwal::updateOrCreate(['karyawan_id' => $id, 'tanggal' => Carbon::parse($tgl)->toDateString()], ['shift_id' => $j['shift']?->id, 'libur' => ! $j['shift'], 'catatan' => 'Tukar shift']);
        $kosong = ['shift' => null];
        $pasang($o->dengan_id, $o->tanggal, $a);
        $pasang($o->karyawan_id, $o->tanggal_ganti, $b);
        if ($o->tanggal->ne($o->tanggal_ganti)) {
            $pasang($o->karyawan_id, $o->tanggal, $kosong);
            $pasang($o->dengan_id, $o->tanggal_ganti, $kosong);
        } else {
            $pasang($o->karyawan_id, $o->tanggal, $b);
        }
    }

    private static function mundur(Dasar $o): void
    {
        $o->karyawan->update(['tanggal_keluar' => $o->tanggal_terakhir, 'alasan_keluar' => 'Mengundurkan diri']);
        TugasHarian::buatDaftarTugas($o->karyawan, 'keluar', $o->tanggal_terakhir);
        Pemberitahuan::kePengelola('karyawan', "{$o->karyawan->nama} mengundurkan diri", 'Hari terakhir '.tgl($o->tanggal_terakhir), "/karyawan/{$o->karyawan_id}", $o->karyawan->perusahaan_id);
    }

    private static function minat(Dasar $o): void
    {
        $k = $o->karyawan;
        $p = Pelamar::firstOrCreate(['email' => $k->email ?: "karyawan{$k->id}@internal.invalid"], ['nama' => $k->nama, 'telepon' => $k->telepon, 'sumber' => 'internal', 'ringkasan' => 'Karyawan internal, '.($k->jabatan?->nama ?? '')]);
        Lamaran::firstOrCreate(['lowongan_id' => $o->lowongan_id, 'pelamar_id' => $p->id], ['token' => Str::random(40), 'catatan' => $o->pesan, 'masuk_tahap_pada' => now()]);
    }
}
