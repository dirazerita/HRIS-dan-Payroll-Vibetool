<?php

namespace App\Modul;

use App\Dukungan\Lingkup;
use App\Jobs\KirimWebhook;
use App\Layanan\Kehadiran;
use App\Layanan\PengelolaCuti;
use App\Layanan\SiarPengumuman;
use App\Layanan\TugasHarian;
use App\Models\Aset;
use App\Models\Dasar;
use App\Models\GajiDiMuka;
use App\Models\Karyawan;
use App\Models\Klaim;
use App\Models\Kontrak;
use App\Models\Lembur;
use App\Models\MutasiCuti;
use App\Models\Pengaturan;
use App\Models\Peran;
use App\Models\PeriodeGaji;
use App\Models\PesanRuang;
use App\Penggajian\MesinGaji;
use App\Penggajian\Regulasi;
use App\Penggajian\Rumus;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/** Pemeriksaan dan akibat khusus per modul, dipakai formulir HR, halaman karyawan, impor, dan API. */
class Pengait
{
    private static function gagal(string $kolom, string $pesan): never
    {
        throw ValidationException::withMessages([$kolom => $pesan]);
    }

    public static function sebelumSimpan(string $modul, Dasar $x): void
    {
        match ($modul) {
            'cuti' => PengelolaCuti::periksa($x),
            'lembur' => self::lembur($x),
            'koreksi_absen' => self::koreksi($x),
            'klaim' => self::klaim($x),
            'kontrak' => self::kontrak($x),
            'komponen_gaji' => self::komponen($x),
            'natura' => $x->kena_pajak = max(0, $x->nilai - $x->batas_bebas),
            'hasil_borongan' => $x->total = (int) round($x->jumlah * $x->tarif),
            'gaji_di_muka' => self::gajiDiMuka($x),
            'pinjaman' => $x->tenor > 60 ? self::gagal('tenor', 'Cicilan paling banyak 60 kali.') : null,
            'pesan_ruang' => self::ruang($x),
            'tukar_shift' => self::tukar($x),
            'lowongan' => $x->slug = $x->slug ?: Str::slug($x->judul).'-'.Str::lower(Str::random(5)),
            'departemen', 'perusahaan', 'tujuan' => self::induk($x),
            'karyawan' => self::atasan($x),
            'kolom_kustom' => $x->nama = Str::snake(Str::lower(Str::ascii($x->nama))),
            'webhook' => KirimWebhook::alamatAman($x->alamat) ? null : self::gagal('alamat', 'Alamat harus https dan bisa dijangkau dari internet.'),
            'siklus_kinerja' => $x->bobot_kpi + $x->bobot_kompetensi + $x->bobot_perilaku === 100 ? null : self::gagal('bobot_kpi', 'Jumlah ketiga bobot harus 100%.'),
            'alur_persetujuan' => self::alur($x),
            'delegasi' => $x->dari_id === $x->ke_id ? self::gagal('ke_id', 'Pengganti harus orang lain.') : null,
            'mesin_absen' => $x->token = $x->token ?: Str::random(32),
            'tes', 'kursus' => self::soal($x),
            default => null,
        };
        self::terkunciGaji($modul, $x);
    }

    /** Data yang sudah masuk gaji tidak boleh diubah diam-diam. */
    private static function terkunciGaji(string $modul, Dasar $x): void
    {
        if (in_array($modul, ['penghasilan_lain', 'hasil_borongan', 'natura', 'klaim', 'gaji_di_muka'], true) && $x->exists && $x->getOriginal('periode_gaji_id')) {
            self::gagal('status', 'Data ini sudah masuk '.(PeriodeGaji::find($x->getOriginal('periode_gaji_id'))?->nama ?? 'periode gaji').' dan tidak bisa diubah.');
        }
    }

    public static function sebelumHapus(string $modul, Dasar $x): void
    {
        self::terkunciGaji($modul, $x);
        if ($modul === 'pinjaman' && $x->status === 'berjalan') {
            self::gagal('status', 'Pinjaman yang sedang berjalan tidak bisa dihapus.');
        }
        if ($modul === 'cuti' && $x->status === 'disetujui') {
            MutasiCuti::where('cuti_id', $x->id)->get()->each->delete(); // saldo kembali
        }
    }

    public static function sesudahSimpan(string $modul, Dasar $x, bool $baru): void
    {
        if ($modul === 'serah_aset') {
            Aset::find($x->aset_id)?->update($x->dikembalikan ? ['status' => 'tersedia', 'pemegang_id' => null] : ['status' => 'dipakai', 'pemegang_id' => $x->karyawan_id]);
        }
        if ($modul === 'riwayat_karier' && ! $x->diterapkan && $x->berlaku->lte(today())) {
            $k = $x->karyawan;
            $lama = $k->gaji_pokok;
            TugasHarian::terapkan($x);
            if ($x->gaji_baru && $x->gaji_baru !== $lama) {
                MesinGaji::buatRapel($k->refresh(), $lama, $x->gaji_baru, $x->berlaku);
            }
        }
        if ($modul === 'kontrak' && $x->perpanjangan_ke > 0 && $baru) {
            Kontrak::where('karyawan_id', $x->karyawan_id)->where('id', '!=', $x->id)->where('status', 'aktif')->get()->each->update(['status' => 'diperpanjang']);
        }
        if (in_array($modul, ['departemen', 'karyawan', 'riwayat_karier'], true)) {
            Lingkup::segarkan();
        }
        if (in_array($modul, ['shift', 'hari_libur', 'pola_kerja'], true)) {
            Kehadiran::segarkan();
        }
        if ($modul === 'pengumuman' && $baru && $x->terbit_pada?->lte(now())) {
            SiarPengumuman::siarkan($x);
        }
    }

    private static function lembur(Dasar $x): void
    {
        $m = Carbon::parse("2000-01-01 {$x->mulai}");
        $s = Carbon::parse("2000-01-01 {$x->selesai}");
        if ($s->lte($m)) {
            $s->addDay();
        }
        $x->jam = round($m->diffInMinutes($s) / 60, 2);
        $k = $x->karyawan;
        $x->jenis_hari = Kehadiran::jenisHariLembur($k, $x->tanggal->toDateString());
        $r = Regulasi::pada($x->tanggal)->ambil('lembur');
        $batas = $x->jenis_hari === 'hari_kerja' ? $r['maks_jam_hari'] : 12;
        if ($x->jam > $batas) {
            self::gagal('selesai', "Lembur paling lama {$batas} jam pada hari itu.");
        }
        if ($x->jenis_hari === 'hari_kerja') {
            $minggu = Lembur::where('karyawan_id', $x->karyawan_id)->whereIn('status', ['diajukan', 'disetujui'])->where('jenis_hari', 'hari_kerja')->when($x->id, fn ($q) => $q->whereKeyNot($x->id))
                ->whereBetween('tanggal', [$x->tanggal->copy()->startOfWeek()->toDateString(), $x->tanggal->copy()->endOfWeek()->toDateString()])->sum('jam');
            if ($minggu + $x->jam > $r['maks_jam_minggu']) {
                self::gagal('selesai', 'Total lembur minggu itu menjadi '.angka($minggu + $x->jam)." jam, melebihi batas {$r['maks_jam_minggu']} jam.");
            }
        }
        if (! $x->persetujuan_karyawan) {
            self::gagal('persetujuan_karyawan', 'Lembur harus disetujui karyawan yang menjalankannya.');
        }
    }

    private static function koreksi(Dasar $x): void
    {
        if (! $x->masuk && ! $x->pulang) {
            self::gagal('masuk', 'Isi jam masuk, jam pulang, atau keduanya.');
        }
        if ($x->tanggal->gt(today())) {
            self::gagal('tanggal', 'Tanggal koreksi tidak boleh di masa depan.');
        }
    }

    private static function klaim(Dasar $x): void
    {
        $j = $x->jenisKlaim;
        $jumlah = $x->disetujui ?: $x->jumlah;
        if ($j->plafon_sekali && $jumlah > $j->plafon_sekali) {
            self::gagal('jumlah', "{$j->nama} paling banyak ".rp($j->plafon_sekali).' sekali klaim.');
        }
        if ($j->plafon_tahun) {
            $pakai = Klaim::where('karyawan_id', $x->karyawan_id)->where('jenis_klaim_id', $j->id)->whereIn('status', ['diajukan', 'disetujui'])->whereYear('tanggal', $x->tanggal->year)->when($x->id, fn ($q) => $q->whereKeyNot($x->id))->get()->sum(fn ($c) => $c->disetujui ?: $c->jumlah);
            if ($pakai + $jumlah > $j->plafon_tahun) {
                self::gagal('jumlah', "Sisa plafon {$j->nama} tahun ini ".rp(max(0, $j->plafon_tahun - $pakai)).'.');
            }
        }
        $tanda = [];
        $serupa = Klaim::whereIn('status', ['diajukan', 'disetujui'])->when($x->id, fn ($q) => $q->whereKeyNot($x->id))->where(function ($q) use ($x) {
            $q->where(fn ($w) => $w->where('tanggal', $x->tanggal->toDateString())->where('jumlah', $x->jumlah)->where('karyawan_id', $x->karyawan_id));
            if ($x->nomor_struk) {
                $q->orWhere('nomor_struk', $x->nomor_struk);
            }
            if ($x->sidik_struk) {
                $q->orWhere('sidik_struk', $x->sidik_struk);
            }
        })->first();
        if ($serupa) {
            $tanda[] = "Mirip klaim #{$serupa->id} ({$serupa->karyawan?->nama}, ".rp($serupa->jumlah).')';
        }
        if ($x->tanggal->lt(today()->subDays(60))) {
            $tanda[] = 'Struk lebih dari 60 hari';
        }
        $x->tanda = $tanda ?: null;
    }

    private static function kontrak(Dasar $x): void
    {
        if ($x->jenis !== 'PKWT') {
            return;
        }
        if (! $x->selesai) {
            self::gagal('selesai', 'PKWT harus punya tanggal selesai.');
        }
        $r = Regulasi::pada($x->mulai)->ambil('pkwt');
        $tahun = $x->perpanjangan_ke > 0 && $r['maks_perpanjangan'] ? 1 : $r['maks_tahun_awal'];
        if ($x->selesai->gt($x->mulai->copy()->addYears($tahun))) {
            self::gagal('selesai', ($x->perpanjangan_ke > 0 ? 'Tiap perpanjangan PKWT' : 'PKWT')." paling lama {$tahun} tahun menurut ".Regulasi::pada($x->mulai)->sumber('pkwt').'.');
        }
        if ($r['maks_perpanjangan'] !== null && $x->perpanjangan_ke > $r['maks_perpanjangan']) {
            self::gagal('perpanjangan_ke', "PKWT hanya bisa diperpanjang {$r['maks_perpanjangan']} kali.");
        }
    }

    private static function komponen(Dasar $x): void
    {
        $x->kode = Str::upper(Str::slug($x->kode, '_'));
        if (in_array($x->kode, ['POKOK', 'LEMBUR', 'ALPA', 'CUTI_POTONG', 'PPH21', 'PPH_DTP', 'TUNJ_PPH', 'THR', 'ANGSURAN', 'KLAIM', 'NATURA', 'GAJI_MUKA', 'TUNJ_SHIFT', 'INSENTIF_SHIFT'], true) || str_starts_with($x->kode, 'BPJS_') || str_starts_with($x->kode, 'P_')) {
            self::gagal('kode', "Kode {$x->kode} dipakai mesin gaji. Pilih kode lain.");
        }
        if ($x->cara === 'rumus') {
            $contoh = array_fill_keys(['pokok', 'pokok_dibayar', 'tunjangan_tetap', 'hadir', 'hari_kerja', 'alpa', 'cuti', 'telat_kali', 'telat_menit', 'pulang_cepat_menit', 'jam_lembur', 'uang_lembur', 'jam_kerja', 'masa_kerja_bulan', 'masa_kerja_tahun', 'upah_harian', 'tanggungan', 'nominal'], 1);
            try {
                Rumus::hitung((string) $x->rumus, $contoh);
            } catch (InvalidArgumentException $e) {
                self::gagal('rumus', $e->getMessage());
            }
        }
    }

    /** Batas gaji di muka: persen dari upah yang sudah dikerjakan bulan ini, dikurangi yang sudah diambil. */
    public static function sisaGajiDiMuka(Karyawan $k): int
    {
        $mulai = today()->startOfMonth();
        $r = Kehadiran::rekap($k, $mulai, today());
        $penuh = Kehadiran::rekap($k, $mulai, today()->endOfMonth())['hari_kerja'] ?: 1;
        $dapat = ($k->jenis_upah === 'harian' ? $k->upah_harian * $r['hadir'] : $k->gaji_pokok * ($r['hadir'] + $r['cuti']) / $penuh) * (int) Pengaturan::ambil('gaji_di_muka_persen') / 100;
        $ambil = GajiDiMuka::where('karyawan_id', $k->id)->whereIn('status', ['diajukan', 'disetujui'])->whereNull('periode_gaji_id')->sum('jumlah');

        return max(0, (int) floor($dapat - $ambil));
    }

    private static function gajiDiMuka(Dasar $x): void
    {
        $x->tanggal ??= today();
        $x->biaya = (int) Pengaturan::ambil('gaji_di_muka_biaya');
        $sisa = self::sisaGajiDiMuka($x->karyawan) + ($x->exists ? (int) $x->getOriginal('jumlah') : 0);
        if ($x->jumlah <= 0 || $x->jumlah > $sisa) {
            self::gagal('jumlah', 'Yang bisa diambil sekarang paling banyak '.rp($sisa).'.');
        }
    }

    private static function ruang(Dasar $x): void
    {
        if ($x->selesai->lte($x->mulai)) {
            self::gagal('selesai', 'Jam selesai harus setelah jam mulai.');
        }
        $b = PesanRuang::with('karyawan')->where('ruang_id', $x->ruang_id)->where('status', 'dipesan')->where('mulai', '<', $x->selesai)->where('selesai', '>', $x->mulai)->when($x->id, fn ($q) => $q->whereKeyNot($x->id))->first();
        if ($b && $x->status !== 'batal') {
            self::gagal('mulai', 'Ruang sudah dipesan '.$b->karyawan?->nama.' pukul '.jam($b->mulai).' sampai '.jam($b->selesai).'.');
        }
    }

    private static function tukar(Dasar $x): void
    {
        if ($x->karyawan_id === $x->dengan_id) {
            self::gagal('dengan_id', 'Pilih rekan lain untuk bertukar.');
        }
        if ($x->tanggal->lt(today()) || $x->tanggal_ganti->lt(today())) {
            self::gagal('tanggal', 'Hanya shift yang belum lewat yang bisa ditukar.');
        }
    }

    private static function induk(Dasar $x): void
    {
        $id = $x->induk_id;
        for ($i = 0; $id && $i < 50; $i++) {
            if ($x->exists && (int) $id === $x->id) {
                self::gagal('induk_id', 'Induk tidak boleh dirinya sendiri atau turunannya.');
            }
            $id = $x::whereKey($id)->value('induk_id');
        }
    }

    private static function atasan(Dasar $x): void
    {
        $id = $x->atasan_id;
        for ($i = 0; $id && $i < 50; $i++) {
            if ($x->exists && (int) $id === $x->id) {
                self::gagal('atasan_id', 'Atasan tidak boleh diri sendiri atau bawahannya.');
            }
            $id = $x::whereKey($id)->value('atasan_id');
        }
    }

    private static function alur(Dasar $x): void
    {
        foreach ($x->langkah as $i => $l) {
            $p = $l['penyetuju'];
            $sah = in_array($p, ['atasan', 'atasan_atasan', 'kepala_departemen', 'hr'], true) || (str_starts_with($p, 'peran:') && Peran::where('nama', substr($p, 6))->exists()) || preg_match('/^karyawan:\d+$/', $p);
            if (! $sah) {
                self::gagal('langkah', 'Penyetuju "'.$p.'" di langkah '.($i + 1).' tidak dikenal.');
            }
        }
    }

    private static function soal(Dasar $x): void
    {
        foreach ($x->soal ?? [] as $i => $s) {
            if (count($s['pilihan']) < 2 || $s['kunci'] < 1 || $s['kunci'] > count($s['pilihan'])) {
                self::gagal('soal', 'Soal '.($i + 1).' perlu paling sedikit 2 pilihan, dan kunci harus nomor salah satunya.');
            }
        }
    }
}
