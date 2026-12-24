<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hari_libur', function (Blueprint $t) {
            $t->id();
            $t->date('tanggal')->index();
            $t->string('nama');
            $t->string('jenis')->default('nasional');
            $t->foreignId('perusahaan_id')->nullable()->constrained('perusahaan')->nullOnDelete();
            $t->timestamps();
        });
        Schema::create('jadwal', function (Blueprint $t) {
            $t->id();
            $t->foreignId('karyawan_id')->constrained('karyawan')->cascadeOnDelete();
            $t->date('tanggal');
            $t->foreignId('shift_id')->nullable()->constrained('shift')->nullOnDelete();
            $t->boolean('libur')->default(false);
            $t->boolean('terbit')->default(true);
            $t->string('catatan')->nullable();
            $t->unique(['karyawan_id', 'tanggal']);
            $t->timestamps();
        });
        Schema::create('absensi', function (Blueprint $t) {
            $t->id();
            $t->foreignId('karyawan_id')->constrained('karyawan')->cascadeOnDelete();
            $t->date('tanggal')->index();
            $t->foreignId('shift_id')->nullable()->constrained('shift')->nullOnDelete();
            $t->dateTime('masuk')->nullable();
            $t->dateTime('pulang')->nullable();
            $t->decimal('masuk_lintang', 11, 7)->nullable();
            $t->decimal('masuk_bujur', 11, 7)->nullable();
            $t->decimal('pulang_lintang', 11, 7)->nullable();
            $t->decimal('pulang_bujur', 11, 7)->nullable();
            $t->decimal('masuk_akurasi', 14, 4)->nullable();
            $t->decimal('pulang_akurasi', 14, 4)->nullable();
            $t->integer('masuk_jarak')->nullable();
            $t->integer('pulang_jarak')->nullable();
            $t->foreignId('lokasi_id')->nullable()->constrained('lokasi')->nullOnDelete();
            $t->string('masuk_foto')->nullable();
            $t->string('pulang_foto')->nullable();
            $t->string('metode')->default('web');
            $t->string('status')->default('hadir')->index();
            $t->integer('telat_menit')->default(0);
            $t->integer('pulang_cepat_menit')->default(0);
            $t->integer('kerja_menit')->default(0);
            $t->integer('istirahat_menit')->default(0);
            $t->string('mode')->default('kantor');
            $t->decimal('skor_wajah', 14, 4)->nullable();
            $t->json('tanda')->nullable();
            $t->text('catatan')->nullable();
            $t->unique(['karyawan_id', 'tanggal']);
            $t->timestamps();
        });
        Schema::create('catatan_absen', function (Blueprint $t) {
            $t->id();
            $t->foreignId('karyawan_id')->constrained('karyawan')->cascadeOnDelete();
            $t->dateTime('waktu');
            $t->string('jenis');
            $t->string('sumber');
            $t->string('kunci_unik')->nullable();
            $t->bigInteger('mesin_absen_id')->nullable();
            $t->decimal('lintang', 11, 7)->nullable();
            $t->decimal('bujur', 11, 7)->nullable();
            $t->boolean('luring')->default(false);
            $t->json('mentah')->nullable();
            $t->unique(['kunci_unik']);
            $t->timestamps();
        });
        Schema::create('mesin_absen', function (Blueprint $t) {
            $t->id();
            $t->foreignId('perusahaan_id')->constrained('perusahaan')->cascadeOnDelete();
            $t->foreignId('lokasi_id')->nullable()->constrained('lokasi')->nullOnDelete();
            $t->string('nama');
            $t->string('merek')->nullable();
            $t->string('nomor_seri');
            $t->string('token');
            $t->dateTime('terakhir_kontak')->nullable();
            $t->boolean('aktif')->default(true);
            $t->unique(['nomor_seri']);
            $t->timestamps();
        });
        Schema::create('koreksi_absen', function (Blueprint $t) {
            $t->id();
            $t->foreignId('karyawan_id')->constrained('karyawan')->cascadeOnDelete();
            $t->date('tanggal');
            $t->string('masuk', 8)->nullable();
            $t->string('pulang', 8)->nullable();
            $t->text('alasan');
            $t->string('lampiran')->nullable();
            $t->string('status')->default('diajukan')->index();
            $t->timestamps();
        });
        Schema::create('lembur', function (Blueprint $t) {
            $t->id();
            $t->foreignId('karyawan_id')->constrained('karyawan')->cascadeOnDelete();
            $t->date('tanggal');
            $t->string('mulai', 8);
            $t->string('selesai', 8);
            $t->decimal('jam', 14, 4)->default(0);
            $t->string('jenis_hari')->default('hari_kerja');
            $t->string('kompensasi')->default('uang');
            $t->text('alasan');
            $t->boolean('persetujuan_karyawan')->default(false);
            $t->string('status')->default('diajukan')->index();
            $t->bigInteger('upah')->default(0);
            $t->timestamps();
        });
        Schema::create('tukar_shift', function (Blueprint $t) {
            $t->id();
            $t->foreignId('karyawan_id')->constrained('karyawan')->cascadeOnDelete();
            $t->foreignId('dengan_id')->constrained('karyawan')->cascadeOnDelete();
            $t->date('tanggal');
            $t->date('tanggal_ganti');
            $t->text('alasan')->nullable();
            $t->boolean('setuju_rekan')->default(false);
            $t->string('status')->default('diajukan')->index();
            $t->timestamps();
        });
        Schema::create('shift_terbuka', function (Blueprint $t) {
            $t->id();
            $t->foreignId('shift_id')->constrained('shift')->cascadeOnDelete();
            $t->foreignId('lokasi_id')->nullable()->constrained('lokasi')->nullOnDelete();
            $t->date('tanggal');
            $t->integer('kebutuhan')->default(1);
            $t->bigInteger('insentif')->default(0);
            $t->string('catatan')->nullable();
            $t->string('status')->default('dibuka');
            $t->timestamps();
        });
        Schema::create('shift_terbuka_ambil', function (Blueprint $t) {
            $t->id();
            $t->foreignId('shift_terbuka_id')->constrained('shift_terbuka')->cascadeOnDelete();
            $t->foreignId('karyawan_id')->constrained('karyawan')->cascadeOnDelete();
            $t->string('status')->default('diterima');
            $t->unique(['shift_terbuka_id', 'karyawan_id']);
            $t->timestamps();
        });
        Schema::create('kunjungan', function (Blueprint $t) {
            $t->id();
            $t->foreignId('karyawan_id')->constrained('karyawan')->cascadeOnDelete();
            $t->string('klien');
            $t->string('alamat')->nullable();
            $t->dateTime('masuk');
            $t->dateTime('pulang')->nullable();
            $t->decimal('lintang', 11, 7);
            $t->decimal('bujur', 11, 7);
            $t->decimal('lintang_pulang', 11, 7)->nullable();
            $t->decimal('bujur_pulang', 11, 7)->nullable();
            $t->string('foto')->nullable();
            $t->text('hasil')->nullable();
            $t->timestamps();
        });
        Schema::create('jejak_lokasi', function (Blueprint $t) {
            $t->id();
            $t->foreignId('karyawan_id')->constrained('karyawan')->cascadeOnDelete();
            $t->dateTime('waktu')->index();
            $t->decimal('lintang', 11, 7);
            $t->decimal('bujur', 11, 7);
            $t->decimal('akurasi', 14, 4)->nullable();
            $t->timestamps();
        });
        Schema::create('proyek', function (Blueprint $t) {
            $t->id();
            $t->foreignId('perusahaan_id')->constrained('perusahaan')->cascadeOnDelete();
            $t->string('kode');
            $t->string('nama');
            $t->string('klien')->nullable();
            $t->date('mulai')->nullable();
            $t->date('selesai')->nullable();
            $t->integer('anggaran_jam')->default(0);
            $t->bigInteger('anggaran')->default(0);
            $t->string('status')->default('berjalan');
            $t->foreignId('penanggung_jawab_id')->nullable()->constrained('karyawan')->nullOnDelete();
            $t->timestamps();
        });
        Schema::create('tugas', function (Blueprint $t) {
            $t->id();
            $t->foreignId('proyek_id')->nullable()->constrained('proyek')->nullOnDelete();
            $t->string('judul');
            $t->text('uraian')->nullable();
            $t->foreignId('karyawan_id')->nullable()->constrained('karyawan')->nullOnDelete();
            $t->date('tenggat')->nullable();
            $t->string('prioritas')->default('sedang');
            $t->string('status')->default('rencana');
            $t->integer('urutan')->default(0);
            $t->timestamps();
        });
        Schema::create('lembar_waktu', function (Blueprint $t) {
            $t->id();
            $t->foreignId('karyawan_id')->constrained('karyawan')->cascadeOnDelete();
            $t->foreignId('proyek_id')->nullable()->constrained('proyek')->nullOnDelete();
            $t->foreignId('tugas_id')->nullable()->constrained('tugas')->nullOnDelete();
            $t->date('tanggal');
            $t->decimal('jam', 14, 4);
            $t->text('uraian')->nullable();
            $t->boolean('tertagih')->default(false);
            $t->string('status')->default('diajukan')->index();
            $t->timestamps();
        });
        Schema::create('jenis_cuti', function (Blueprint $t) {
            $t->id();
            $t->string('kode');
            $t->string('nama');
            $t->boolean('berbayar')->default(true);
            $t->boolean('potong_saldo')->default(false);
            $t->decimal('jatah', 14, 4)->default(0);
            $t->string('akrual')->default('tahunan');
            $t->integer('min_bulan_kerja')->default(0);
            $t->decimal('maks_bawa', 14, 4)->default(0);
            $t->integer('hangus_bulan')->default(0);
            $t->boolean('perlu_lampiran')->default(false);
            $t->integer('maks_hari')->default(0);
            $t->string('jenis_kelamin')->nullable();
            $t->boolean('hitung_kalender')->default(false);
            $t->boolean('bisa_diuangkan')->default(false);
            $t->integer('persen_upah')->default(100);
            $t->string('dasar_hukum')->nullable();
            $t->boolean('aktif')->default(true);
            $t->unique(['kode']);
            $t->timestamps();
        });
        Schema::create('mutasi_cuti', function (Blueprint $t) {
            $t->id();
            $t->foreignId('karyawan_id')->constrained('karyawan')->cascadeOnDelete();
            $t->foreignId('jenis_cuti_id')->constrained('jenis_cuti')->cascadeOnDelete();
            $t->integer('tahun');
            $t->string('jenis');
            $t->decimal('jumlah', 14, 4);
            $t->date('tanggal');
            $t->date('kedaluwarsa')->nullable();
            $t->string('keterangan')->nullable();
            $t->bigInteger('cuti_id')->nullable()->index();
            $t->index(['karyawan_id', 'jenis_cuti_id', 'tahun']);
            $t->timestamps();
        });
        Schema::create('cuti', function (Blueprint $t) {
            $t->id();
            $t->foreignId('karyawan_id')->constrained('karyawan')->cascadeOnDelete();
            $t->foreignId('jenis_cuti_id')->constrained('jenis_cuti')->cascadeOnDelete();
            $t->date('mulai');
            $t->date('selesai');
            $t->boolean('setengah_hari')->default(false);
            $t->decimal('hari', 14, 4)->default(0);
            $t->text('alasan')->nullable();
            $t->string('lampiran')->nullable();
            $t->foreignId('pengganti_id')->nullable()->constrained('karyawan')->nullOnDelete();
            $t->string('status')->default('diajukan')->index();
            $t->timestamps();
        });
        Schema::create('tanggal_blokir_cuti', function (Blueprint $t) {
            $t->id();
            $t->date('mulai');
            $t->date('selesai');
            $t->foreignId('departemen_id')->nullable()->constrained('departemen')->nullOnDelete();
            $t->string('alasan');
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::disableForeignKeyConstraints();
        Schema::dropIfExists('tanggal_blokir_cuti');
        Schema::dropIfExists('cuti');
        Schema::dropIfExists('mutasi_cuti');
        Schema::dropIfExists('jenis_cuti');
        Schema::dropIfExists('lembar_waktu');
        Schema::dropIfExists('tugas');
        Schema::dropIfExists('proyek');
        Schema::dropIfExists('jejak_lokasi');
        Schema::dropIfExists('kunjungan');
        Schema::dropIfExists('shift_terbuka_ambil');
        Schema::dropIfExists('shift_terbuka');
        Schema::dropIfExists('tukar_shift');
        Schema::dropIfExists('lembur');
        Schema::dropIfExists('koreksi_absen');
        Schema::dropIfExists('mesin_absen');
        Schema::dropIfExists('catatan_absen');
        Schema::dropIfExists('absensi');
        Schema::dropIfExists('jadwal');
        Schema::dropIfExists('hari_libur');
    }
};
