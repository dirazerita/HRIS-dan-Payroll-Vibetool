<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('permintaan_tk', function (Blueprint $t) {
            $t->id();
            $t->foreignId('karyawan_id')->nullable()->constrained('karyawan')->nullOnDelete();
            $t->foreignId('departemen_id')->nullable()->constrained('departemen')->nullOnDelete();
            $t->foreignId('jabatan_id')->nullable()->constrained('jabatan')->nullOnDelete();
            $t->integer('jumlah')->default(1);
            $t->string('jenis')->default('penambahan');
            $t->date('dibutuhkan')->nullable();
            $t->text('alasan');
            $t->bigInteger('gaji_min')->default(0);
            $t->bigInteger('gaji_maks')->default(0);
            $t->string('status')->default('diajukan')->index();
            $t->timestamps();
        });
        Schema::create('lowongan', function (Blueprint $t) {
            $t->id();
            $t->foreignId('perusahaan_id')->constrained('perusahaan')->cascadeOnDelete();
            $t->foreignId('permintaan_tk_id')->nullable()->constrained('permintaan_tk')->nullOnDelete();
            $t->string('judul');
            $t->string('slug');
            $t->foreignId('departemen_id')->nullable()->constrained('departemen')->nullOnDelete();
            $t->foreignId('jabatan_id')->nullable()->constrained('jabatan')->nullOnDelete();
            $t->string('lokasi')->nullable();
            $t->string('jenis_kerja')->default('PKWT');
            $t->text('uraian');
            $t->text('syarat');
            $t->text('kata_kunci')->nullable();
            $t->bigInteger('gaji_min')->default(0);
            $t->bigInteger('gaji_maks')->default(0);
            $t->boolean('tampil_gaji')->default(false);
            $t->integer('kuota')->default(1);
            $t->date('tutup')->nullable();
            $t->string('status')->default('draf');
            $t->unique(['slug']);
            $t->timestamps();
        });
        Schema::create('pelamar', function (Blueprint $t) {
            $t->id();
            $t->string('nama');
            $t->string('email')->index();
            $t->string('telepon')->nullable();
            $t->string('kota')->nullable();
            $t->string('pendidikan')->nullable();
            $t->integer('pengalaman_tahun')->default(0);
            $t->text('ringkasan')->nullable();
            $t->text('keahlian')->nullable();
            $t->string('sumber')->default('situs');
            $t->string('tautan')->nullable();
            $t->string('cv')->nullable();
            $t->text('teks_cv')->nullable();
            $t->boolean('bank_talenta')->default(false);
            $t->dateTime('persetujuan_data')->nullable();
            $t->date('hapus_setelah')->nullable();
            $t->timestamps();
        });
        Schema::create('lamaran', function (Blueprint $t) {
            $t->id();
            $t->foreignId('lowongan_id')->constrained('lowongan')->cascadeOnDelete();
            $t->foreignId('pelamar_id')->constrained('pelamar')->cascadeOnDelete();
            $t->string('tahap')->default('masuk')->index();
            $t->decimal('skor', 14, 4)->nullable();
            $t->json('skor_rincian')->nullable();
            $t->bigInteger('gaji_harapan')->default(0);
            $t->foreignId('perujuk_id')->nullable()->constrained('karyawan')->nullOnDelete();
            $t->string('token')->index();
            $t->string('alasan_tolak')->nullable();
            $t->dateTime('masuk_tahap_pada')->nullable();
            $t->text('catatan')->nullable();
            $t->foreignId('karyawan_id')->nullable()->constrained('karyawan')->nullOnDelete();
            $t->unique(['lowongan_id', 'pelamar_id']);
            $t->timestamps();
        });
        Schema::create('wawancara', function (Blueprint $t) {
            $t->id();
            $t->foreignId('lamaran_id')->constrained('lamaran')->cascadeOnDelete();
            $t->dateTime('waktu');
            $t->integer('durasi_menit')->default(60);
            $t->string('cara')->default('luring');
            $t->string('tempat')->nullable();
            $t->foreignId('pewawancara_id')->nullable()->constrained('karyawan')->nullOnDelete();
            $t->string('status')->default('terjadwal');
            $t->json('nilai')->nullable();
            $t->string('rekomendasi')->nullable();
            $t->text('catatan')->nullable();
            $t->timestamps();
        });
        Schema::create('tes', function (Blueprint $t) {
            $t->id();
            $t->string('nama');
            $t->string('jenis')->default('pengetahuan');
            $t->integer('durasi_menit')->default(30);
            $t->integer('nilai_lulus')->default(70);
            $t->json('soal');
            $t->boolean('aktif')->default(true);
            $t->timestamps();
        });
        Schema::create('hasil_tes', function (Blueprint $t) {
            $t->id();
            $t->foreignId('tes_id')->constrained('tes')->cascadeOnDelete();
            $t->foreignId('lamaran_id')->constrained('lamaran')->cascadeOnDelete();
            $t->string('token')->index();
            $t->dateTime('mulai')->nullable();
            $t->dateTime('selesai')->nullable();
            $t->json('jawaban')->nullable();
            $t->decimal('nilai', 14, 4)->nullable();
            $t->boolean('lulus')->default(false);
            $t->timestamps();
        });
        Schema::create('penawaran', function (Blueprint $t) {
            $t->id();
            $t->foreignId('lamaran_id')->constrained('lamaran')->cascadeOnDelete();
            $t->bigInteger('gaji_pokok');
            $t->bigInteger('tunjangan')->default(0);
            $t->date('mulai_kerja');
            $t->date('berlaku_sampai');
            $t->string('status_kerja')->default('PKWT');
            $t->text('catatan')->nullable();
            $t->string('status')->default('draf');
            $t->string('token')->index();
            $t->dateTime('dijawab_pada')->nullable();
            $t->string('nama_ttd')->nullable();
            $t->timestamps();
        });
        Schema::create('siklus_kinerja', function (Blueprint $t) {
            $t->id();
            $t->string('nama');
            $t->date('mulai');
            $t->date('selesai');
            $t->string('jenis')->default('tahunan');
            $t->integer('bobot_kpi')->default(60);
            $t->integer('bobot_kompetensi')->default(30);
            $t->integer('bobot_perilaku')->default(10);
            $t->boolean('pakai_360')->default(true);
            $t->json('pertanyaan')->nullable();
            $t->string('status')->default('disiapkan');
            $t->timestamps();
        });
        Schema::create('kpi', function (Blueprint $t) {
            $t->id();
            $t->foreignId('karyawan_id')->constrained('karyawan')->cascadeOnDelete();
            $t->foreignId('siklus_kinerja_id')->nullable()->constrained('siklus_kinerja')->nullOnDelete();
            $t->string('nama');
            $t->string('satuan')->nullable();
            $t->decimal('target', 14, 4);
            $t->decimal('realisasi', 14, 4)->default(0);
            $t->decimal('bobot', 14, 4)->default(0);
            $t->string('arah')->default('naik');
            $t->string('sumber_data')->nullable();
            $t->string('status')->default('berjalan');
            $t->timestamps();
        });
        Schema::create('tujuan', function (Blueprint $t) {
            $t->id();
            $t->foreignId('induk_id')->nullable()->constrained('tujuan')->nullOnDelete();
            $t->foreignId('karyawan_id')->nullable()->constrained('karyawan')->nullOnDelete();
            $t->foreignId('departemen_id')->nullable()->constrained('departemen')->nullOnDelete();
            $t->string('judul');
            $t->text('uraian')->nullable();
            $t->string('periode');
            $t->string('tingkat')->default('individu');
            $t->string('status')->default('berjalan');
            $t->timestamps();
        });
        Schema::create('hasil_kunci', function (Blueprint $t) {
            $t->id();
            $t->foreignId('tujuan_id')->constrained('tujuan')->cascadeOnDelete();
            $t->string('judul');
            $t->decimal('awal', 14, 4)->default(0);
            $t->decimal('target', 14, 4);
            $t->decimal('sekarang', 14, 4)->default(0);
            $t->string('satuan')->nullable();
            $t->timestamps();
        });
        Schema::create('penilaian', function (Blueprint $t) {
            $t->id();
            $t->foreignId('siklus_kinerja_id')->constrained('siklus_kinerja')->cascadeOnDelete();
            $t->foreignId('karyawan_id')->constrained('karyawan')->cascadeOnDelete();
            $t->foreignId('penilai_id')->constrained('karyawan')->cascadeOnDelete();
            $t->string('peran_penilai');
            $t->json('jawaban')->nullable();
            $t->decimal('nilai', 14, 4)->nullable();
            $t->text('catatan')->nullable();
            $t->text('kekuatan')->nullable();
            $t->text('perbaikan')->nullable();
            $t->string('status')->default('menunggu');
            $t->unique(['siklus_kinerja_id', 'karyawan_id', 'penilai_id']);
            $t->timestamps();
        });
        Schema::create('hasil_kinerja', function (Blueprint $t) {
            $t->id();
            $t->foreignId('siklus_kinerja_id')->constrained('siklus_kinerja')->cascadeOnDelete();
            $t->foreignId('karyawan_id')->constrained('karyawan')->cascadeOnDelete();
            $t->decimal('nilai_kpi', 14, 4)->nullable();
            $t->decimal('nilai_kompetensi', 14, 4)->nullable();
            $t->decimal('nilai_perilaku', 14, 4)->nullable();
            $t->decimal('nilai_akhir', 14, 4)->nullable();
            $t->decimal('nilai_kalibrasi', 14, 4)->nullable();
            $t->integer('potensi')->nullable();
            $t->string('predikat')->nullable();
            $t->text('catatan_kalibrasi')->nullable();
            $t->boolean('terbit')->default(false);
            $t->unique(['siklus_kinerja_id', 'karyawan_id']);
            $t->timestamps();
        });
        Schema::create('kompetensi', function (Blueprint $t) {
            $t->id();
            $t->string('nama');
            $t->string('kelompok')->nullable();
            $t->text('uraian')->nullable();
            $t->timestamps();
        });
        Schema::create('kompetensi_jabatan', function (Blueprint $t) {
            $t->id();
            $t->foreignId('jabatan_id')->constrained('jabatan')->cascadeOnDelete();
            $t->foreignId('kompetensi_id')->constrained('kompetensi')->cascadeOnDelete();
            $t->integer('tingkat')->default(3);
            $t->unique(['jabatan_id', 'kompetensi_id']);
            $t->timestamps();
        });
        Schema::create('kompetensi_karyawan', function (Blueprint $t) {
            $t->id();
            $t->foreignId('karyawan_id')->constrained('karyawan')->cascadeOnDelete();
            $t->foreignId('kompetensi_id')->constrained('kompetensi')->cascadeOnDelete();
            $t->integer('tingkat')->default(1);
            $t->string('bukti')->nullable();
            $t->date('dinilai_pada')->nullable();
            $t->unique(['karyawan_id', 'kompetensi_id']);
            $t->timestamps();
        });
        Schema::create('umpan_balik', function (Blueprint $t) {
            $t->id();
            $t->foreignId('dari_id')->constrained('karyawan')->cascadeOnDelete();
            $t->foreignId('ke_id')->constrained('karyawan')->cascadeOnDelete();
            $t->string('jenis')->default('apresiasi');
            $t->text('isi');
            $t->boolean('terbuka')->default(true);
            $t->integer('poin')->default(0);
            $t->string('lencana')->nullable();
            $t->timestamps();
        });
        Schema::create('obrolan_11', function (Blueprint $t) {
            $t->id();
            $t->foreignId('atasan_id')->constrained('karyawan')->cascadeOnDelete();
            $t->foreignId('karyawan_id')->constrained('karyawan')->cascadeOnDelete();
            $t->dateTime('waktu');
            $t->text('agenda')->nullable();
            $t->text('catatan')->nullable();
            $t->text('tindak_lanjut')->nullable();
            $t->string('status')->default('terjadwal');
            $t->timestamps();
        });
        Schema::create('pengembangan', function (Blueprint $t) {
            $t->id();
            $t->foreignId('karyawan_id')->constrained('karyawan')->cascadeOnDelete();
            $t->string('sasaran');
            $t->text('kegiatan');
            $t->foreignId('kompetensi_id')->nullable()->constrained('kompetensi')->nullOnDelete();
            $t->foreignId('mentor_id')->nullable()->constrained('karyawan')->nullOnDelete();
            $t->date('tenggat')->nullable();
            $t->integer('kemajuan')->default(0);
            $t->string('status')->default('berjalan');
            $t->timestamps();
        });
        Schema::create('suksesi', function (Blueprint $t) {
            $t->id();
            $t->string('posisi_kunci');
            $t->foreignId('jabatan_id')->nullable()->constrained('jabatan')->nullOnDelete();
            $t->foreignId('pemegang_id')->nullable()->constrained('karyawan')->nullOnDelete();
            $t->foreignId('calon_id')->nullable()->constrained('karyawan')->nullOnDelete();
            $t->string('kesiapan')->default('1-2_tahun');
            $t->string('risiko_keluar')->default('sedang');
            $t->text('catatan')->nullable();
            $t->timestamps();
        });
        Schema::create('minat_internal', function (Blueprint $t) {
            $t->id();
            $t->foreignId('karyawan_id')->constrained('karyawan')->cascadeOnDelete();
            $t->foreignId('lowongan_id')->constrained('lowongan')->cascadeOnDelete();
            $t->text('pesan')->nullable();
            $t->string('status')->default('diajukan')->index();
            $t->timestamps();
        });
        Schema::create('pelatihan', function (Blueprint $t) {
            $t->id();
            $t->string('nama');
            $t->string('penyelenggara')->nullable();
            $t->string('jenis')->default('internal');
            $t->date('mulai');
            $t->date('selesai');
            $t->string('tempat')->nullable();
            $t->bigInteger('biaya')->default(0);
            $t->integer('kuota')->default(20);
            $t->foreignId('kompetensi_id')->nullable()->constrained('kompetensi')->nullOnDelete();
            $t->text('uraian')->nullable();
            $t->string('status')->default('rencana');
            $t->timestamps();
        });
        Schema::create('peserta_pelatihan', function (Blueprint $t) {
            $t->id();
            $t->foreignId('pelatihan_id')->constrained('pelatihan')->cascadeOnDelete();
            $t->foreignId('karyawan_id')->constrained('karyawan')->cascadeOnDelete();
            $t->string('status')->default('terdaftar');
            $t->integer('nilai_awal')->nullable();
            $t->integer('nilai_akhir')->nullable();
            $t->integer('kepuasan')->nullable();
            $t->text('catatan')->nullable();
            $t->unique(['pelatihan_id', 'karyawan_id']);
            $t->timestamps();
        });
        Schema::create('kursus', function (Blueprint $t) {
            $t->id();
            $t->string('judul');
            $t->text('ringkasan')->nullable();
            $t->string('sampul')->nullable();
            $t->boolean('wajib')->default(false);
            $t->integer('durasi_menit')->default(30);
            $t->integer('nilai_lulus')->default(70);
            $t->json('soal')->nullable();
            $t->integer('masa_berlaku_bulan')->default(0);
            $t->string('status')->default('draf');
            $t->timestamps();
        });
        Schema::create('materi', function (Blueprint $t) {
            $t->id();
            $t->foreignId('kursus_id')->constrained('kursus')->cascadeOnDelete();
            $t->string('judul');
            $t->string('jenis')->default('teks');
            $t->text('isi')->nullable();
            $t->string('tautan')->nullable();
            $t->string('berkas')->nullable();
            $t->integer('urutan')->default(0);
            $t->timestamps();
        });
        Schema::create('kemajuan_kursus', function (Blueprint $t) {
            $t->id();
            $t->foreignId('kursus_id')->constrained('kursus')->cascadeOnDelete();
            $t->foreignId('karyawan_id')->constrained('karyawan')->cascadeOnDelete();
            $t->json('materi_selesai')->nullable();
            $t->decimal('nilai', 14, 4)->nullable();
            $t->integer('percobaan')->default(0);
            $t->dateTime('lulus_pada')->nullable();
            $t->string('nomor_sertifikat')->nullable();
            $t->date('tenggat')->nullable();
            $t->unique(['kursus_id', 'karyawan_id']);
            $t->timestamps();
        });
        Schema::create('sertifikat', function (Blueprint $t) {
            $t->id();
            $t->foreignId('karyawan_id')->constrained('karyawan')->cascadeOnDelete();
            $t->string('nama');
            $t->string('nomor')->nullable();
            $t->string('penerbit')->nullable();
            $t->date('terbit');
            $t->date('kedaluwarsa')->nullable();
            $t->string('berkas')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::disableForeignKeyConstraints();
        Schema::dropIfExists('sertifikat');
        Schema::dropIfExists('kemajuan_kursus');
        Schema::dropIfExists('materi');
        Schema::dropIfExists('kursus');
        Schema::dropIfExists('peserta_pelatihan');
        Schema::dropIfExists('pelatihan');
        Schema::dropIfExists('minat_internal');
        Schema::dropIfExists('suksesi');
        Schema::dropIfExists('pengembangan');
        Schema::dropIfExists('obrolan_11');
        Schema::dropIfExists('umpan_balik');
        Schema::dropIfExists('kompetensi_karyawan');
        Schema::dropIfExists('kompetensi_jabatan');
        Schema::dropIfExists('kompetensi');
        Schema::dropIfExists('hasil_kinerja');
        Schema::dropIfExists('penilaian');
        Schema::dropIfExists('hasil_kunci');
        Schema::dropIfExists('tujuan');
        Schema::dropIfExists('kpi');
        Schema::dropIfExists('siklus_kinerja');
        Schema::dropIfExists('penawaran');
        Schema::dropIfExists('hasil_tes');
        Schema::dropIfExists('tes');
        Schema::dropIfExists('wawancara');
        Schema::dropIfExists('lamaran');
        Schema::dropIfExists('pelamar');
        Schema::dropIfExists('lowongan');
        Schema::dropIfExists('permintaan_tk');
    }
};
