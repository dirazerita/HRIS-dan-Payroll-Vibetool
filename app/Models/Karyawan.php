<?php

namespace App\Models;

use App\Dukungan\Tanggal;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Karyawan extends Dasar
{
    protected $table = 'karyawan';

    protected function casts(): array
    {
        return [
            'tanggal_lahir' => Tanggal::class,
            'nik_ktp' => 'encrypted',
            'npwp' => 'encrypted',
            'no_kk' => 'encrypted',
            'paspor' => 'encrypted',
            'tanggal_masuk' => Tanggal::class,
            'akhir_percobaan' => Tanggal::class,
            'tanggal_keluar' => Tanggal::class,
            'gaji_pokok' => 'integer',
            'upah_harian' => 'integer',
            'pajak_disetahunkan' => 'boolean',
            'dtp' => 'boolean',
            'neto_sebelumnya' => 'integer',
            'pph_sebelumnya' => 'integer',
            'rekening' => 'encrypted',
            'bpjs_kes' => 'encrypted',
            'bpjs_tk' => 'encrypted',
            'ikut_kes' => 'boolean',
            'ikut_jht' => 'boolean',
            'ikut_jp' => 'boolean',
            'ikut_jkk' => 'boolean',
            'ikut_jkm' => 'boolean',
            'keluarga_tambahan' => 'integer',
            'sidik_wajah' => 'encrypted:array',
            'izin_biometrik' => 'datetime',
            'kustom' => 'array',
            'tahan_gaji' => 'boolean',
        ];
    }

    public function perusahaan(): BelongsTo
    {
        return $this->belongsTo(Perusahaan::class, 'perusahaan_id');
    }

    public function departemen(): BelongsTo
    {
        return $this->belongsTo(Departemen::class, 'departemen_id');
    }

    public function jabatan(): BelongsTo
    {
        return $this->belongsTo(Jabatan::class, 'jabatan_id');
    }

    public function posisi(): BelongsTo
    {
        return $this->belongsTo(Posisi::class, 'posisi_id');
    }

    public function lokasi(): BelongsTo
    {
        return $this->belongsTo(Lokasi::class, 'lokasi_id');
    }

    public function atasan(): BelongsTo
    {
        return $this->belongsTo(Karyawan::class, 'atasan_id');
    }

    public function pusatBiaya(): BelongsTo
    {
        return $this->belongsTo(PusatBiaya::class, 'pusat_biaya_id');
    }

    public function kelompokGaji(): BelongsTo
    {
        return $this->belongsTo(KelompokGaji::class, 'kelompok_gaji_id');
    }

    public function polaKerja(): BelongsTo
    {
        return $this->belongsTo(PolaKerja::class, 'pola_kerja_id');
    }

    public function keluarga(): HasMany
    {
        return $this->hasMany(Keluarga::class, 'karyawan_id');
    }

    public function pendidikan(): HasMany
    {
        return $this->hasMany(Pendidikan::class, 'karyawan_id');
    }

    public function pengalamanKerja(): HasMany
    {
        return $this->hasMany(PengalamanKerja::class, 'karyawan_id');
    }

    public function kontrak(): HasMany
    {
        return $this->hasMany(Kontrak::class, 'karyawan_id');
    }

    public function riwayatKarier(): HasMany
    {
        return $this->hasMany(RiwayatKarier::class, 'karyawan_id');
    }

    public function dokumenKaryawan(): HasMany
    {
        return $this->hasMany(DokumenKaryawan::class, 'karyawan_id');
    }

    public function suratPeringatan(): HasMany
    {
        return $this->hasMany(SuratPeringatan::class, 'karyawan_id');
    }

    public function serahAset(): HasMany
    {
        return $this->hasMany(SerahAset::class, 'karyawan_id');
    }

    public function surat(): HasMany
    {
        return $this->hasMany(Surat::class, 'karyawan_id');
    }

    public function daftarTugas(): HasMany
    {
        return $this->hasMany(DaftarTugas::class, 'karyawan_id');
    }

    public function perubahanData(): HasMany
    {
        return $this->hasMany(PerubahanData::class, 'karyawan_id');
    }

    public function pengunduranDiri(): HasMany
    {
        return $this->hasMany(PengunduranDiri::class, 'karyawan_id');
    }

    public function wawancaraKeluar(): HasMany
    {
        return $this->hasMany(WawancaraKeluar::class, 'karyawan_id');
    }

    public function penyelesaianAkhir(): HasMany
    {
        return $this->hasMany(PenyelesaianAkhir::class, 'karyawan_id');
    }

    public function jadwal(): HasMany
    {
        return $this->hasMany(Jadwal::class, 'karyawan_id');
    }

    public function absensi(): HasMany
    {
        return $this->hasMany(Absensi::class, 'karyawan_id');
    }

    public function catatanAbsen(): HasMany
    {
        return $this->hasMany(CatatanAbsen::class, 'karyawan_id');
    }

    public function koreksiAbsen(): HasMany
    {
        return $this->hasMany(KoreksiAbsen::class, 'karyawan_id');
    }

    public function lembur(): HasMany
    {
        return $this->hasMany(Lembur::class, 'karyawan_id');
    }

    public function tukarShift(): HasMany
    {
        return $this->hasMany(TukarShift::class, 'karyawan_id');
    }

    public function shiftTerbukaAmbil(): HasMany
    {
        return $this->hasMany(ShiftTerbukaAmbil::class, 'karyawan_id');
    }

    public function kunjungan(): HasMany
    {
        return $this->hasMany(Kunjungan::class, 'karyawan_id');
    }

    public function jejakLokasi(): HasMany
    {
        return $this->hasMany(JejakLokasi::class, 'karyawan_id');
    }

    public function tugas(): HasMany
    {
        return $this->hasMany(Tugas::class, 'karyawan_id');
    }

    public function lembarWaktu(): HasMany
    {
        return $this->hasMany(LembarWaktu::class, 'karyawan_id');
    }

    public function mutasiCuti(): HasMany
    {
        return $this->hasMany(MutasiCuti::class, 'karyawan_id');
    }

    public function cuti(): HasMany
    {
        return $this->hasMany(Cuti::class, 'karyawan_id');
    }

    public function komponenKaryawan(): HasMany
    {
        return $this->hasMany(KomponenKaryawan::class, 'karyawan_id');
    }

    public function slipGaji(): HasMany
    {
        return $this->hasMany(SlipGaji::class, 'karyawan_id');
    }

    public function penghasilanLain(): HasMany
    {
        return $this->hasMany(PenghasilanLain::class, 'karyawan_id');
    }

    public function hasilBorongan(): HasMany
    {
        return $this->hasMany(HasilBorongan::class, 'karyawan_id');
    }

    public function natura(): HasMany
    {
        return $this->hasMany(Natura::class, 'karyawan_id');
    }

    public function pinjaman(): HasMany
    {
        return $this->hasMany(Pinjaman::class, 'karyawan_id');
    }

    public function klaim(): HasMany
    {
        return $this->hasMany(Klaim::class, 'karyawan_id');
    }

    public function perjalananDinas(): HasMany
    {
        return $this->hasMany(PerjalananDinas::class, 'karyawan_id');
    }

    public function gajiDiMuka(): HasMany
    {
        return $this->hasMany(GajiDiMuka::class, 'karyawan_id');
    }

    public function usulanMerit(): HasMany
    {
        return $this->hasMany(UsulanMerit::class, 'karyawan_id');
    }

    public function buktiPotong(): HasMany
    {
        return $this->hasMany(BuktiPotong::class, 'karyawan_id');
    }

    public function permintaanTk(): HasMany
    {
        return $this->hasMany(PermintaanTk::class, 'karyawan_id');
    }

    public function lamaran(): HasMany
    {
        return $this->hasMany(Lamaran::class, 'karyawan_id');
    }

    public function kpi(): HasMany
    {
        return $this->hasMany(Kpi::class, 'karyawan_id');
    }

    public function tujuan(): HasMany
    {
        return $this->hasMany(Tujuan::class, 'karyawan_id');
    }

    public function penilaian(): HasMany
    {
        return $this->hasMany(Penilaian::class, 'karyawan_id');
    }

    public function hasilKinerja(): HasMany
    {
        return $this->hasMany(HasilKinerja::class, 'karyawan_id');
    }

    public function kompetensiKaryawan(): HasMany
    {
        return $this->hasMany(KompetensiKaryawan::class, 'karyawan_id');
    }

    public function obrolan11(): HasMany
    {
        return $this->hasMany(Obrolan11::class, 'karyawan_id');
    }

    public function pengembangan(): HasMany
    {
        return $this->hasMany(Pengembangan::class, 'karyawan_id');
    }

    public function minatInternal(): HasMany
    {
        return $this->hasMany(MinatInternal::class, 'karyawan_id');
    }

    public function pesertaPelatihan(): HasMany
    {
        return $this->hasMany(PesertaPelatihan::class, 'karyawan_id');
    }

    public function kemajuanKursus(): HasMany
    {
        return $this->hasMany(KemajuanKursus::class, 'karyawan_id');
    }

    public function sertifikat(): HasMany
    {
        return $this->hasMany(Sertifikat::class, 'karyawan_id');
    }

    public function bacaPengumuman(): HasMany
    {
        return $this->hasMany(BacaPengumuman::class, 'karyawan_id');
    }

    public function ikutSurvei(): HasMany
    {
        return $this->hasMany(IkutSurvei::class, 'karyawan_id');
    }

    public function jawabanSurvei(): HasMany
    {
        return $this->hasMany(JawabanSurvei::class, 'karyawan_id');
    }

    public function kiriman(): HasMany
    {
        return $this->hasMany(Kiriman::class, 'karyawan_id');
    }

    public function komentar(): HasMany
    {
        return $this->hasMany(Komentar::class, 'karyawan_id');
    }

    public function suka(): HasMany
    {
        return $this->hasMany(Suka::class, 'karyawan_id');
    }

    public function tukarHadiah(): HasMany
    {
        return $this->hasMany(TukarHadiah::class, 'karyawan_id');
    }

    public function suasanaHati(): HasMany
    {
        return $this->hasMany(SuasanaHati::class, 'karyawan_id');
    }

    public function tiket(): HasMany
    {
        return $this->hasMany(Tiket::class, 'karyawan_id');
    }

    public function setujuArtikel(): HasMany
    {
        return $this->hasMany(SetujuArtikel::class, 'karyawan_id');
    }

    public function pesanRuang(): HasMany
    {
        return $this->hasMany(PesanRuang::class, 'karyawan_id');
    }

    public function insidenK3(): HasMany
    {
        return $this->hasMany(InsidenK3::class, 'karyawan_id');
    }

    public function isianFormulir(): HasMany
    {
        return $this->hasMany(IsianFormulir::class, 'karyawan_id');
    }

    public function kasKecil(): HasMany
    {
        return $this->hasMany(KasKecil::class, 'karyawan_id');
    }
}
