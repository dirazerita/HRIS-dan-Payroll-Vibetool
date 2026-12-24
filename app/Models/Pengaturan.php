<?php

namespace App\Models;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;

class Pengaturan extends Dasar
{
    protected $table = 'pengaturan';

    public const MEREK = 'Dibuat Oleh : Harindra Darmawan. Powered By Vibetool.Id';

    public const BAWAAN = [
        'nama_aplikasi' => 'HRIS & Payroll Vibetool',
        'absen_foto' => '1', 'absen_lokasi' => 'tandai', 'absen_wajah' => 'mati', 'ambang_wajah' => '0.5', 'absen_akurasi_maks' => '200',
        'potong_alpa' => '1', 'gaji_dua_orang' => '1', 'batas_potongan_persen' => '50', 'ambang_perubahan_gaji' => '30',
        'kiosk_aktif' => '0', 'lacak_lokasi' => '0', 'gaji_di_muka_persen' => '50', 'gaji_di_muka_biaya' => '0',
        'email_aktif' => '0', 'wa_aktif' => '0', 'wa_penyedia' => 'fonnte', 'ai_aktif' => '0', 'ai_model' => 'claude-haiku-5-5', 'google_aktif' => '0',
        'hapus_pelamar_bulan' => '12', 'hapus_jejak_hari' => '90', 'hapus_foto_absen_bulan' => '12',
        'akun_beban_gaji' => '6101', 'akun_utang_gaji' => '2101', 'akun_utang_pph' => '2102', 'akun_utang_bpjs' => '2103', 'akun_beban_bpjs' => '6102', 'akun_piutang_karyawan' => '1105',
    ];

    public const RAHASIA = ['email_sandi', 'wa_token', 'ai_kunci', 'google_rahasia'];

    public static function ambil(string $kunci, ?string $bawaan = null): ?string
    {
        $semua = Cache::rememberForever('pengaturan', fn () => self::query()->get(['kunci', 'nilai', 'rahasia'])->mapWithKeys(fn ($p) => [$p->kunci => [$p->nilai, (bool) $p->rahasia]])->all());
        [$nilai, $rahasia] = $semua[$kunci] ?? [null, false];
        if ($nilai !== null && $nilai !== '' && $rahasia) {
            return rescue(fn () => Crypt::decryptString($nilai), null, false);
        }

        return $nilai ?? $bawaan ?? self::BAWAAN[$kunci] ?? null;
    }

    public static function nyala(string $kunci): bool
    {
        return self::ambil($kunci) === '1';
    }

    public static function simpan(string $kunci, ?string $nilai): void
    {
        $rahasia = in_array($kunci, self::RAHASIA, true);
        self::updateOrCreate(['kunci' => $kunci], ['nilai' => $rahasia && $nilai ? Crypt::encryptString($nilai) : $nilai, 'rahasia' => $rahasia]);
        Cache::forget('pengaturan');
    }
}
