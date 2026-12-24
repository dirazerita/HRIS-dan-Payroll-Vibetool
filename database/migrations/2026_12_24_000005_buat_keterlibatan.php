<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pengumuman', function (Blueprint $t) {
            $t->id();
            $t->string('judul');
            $t->text('isi');
            $t->string('kategori')->default('umum');
            $t->foreignId('perusahaan_id')->nullable()->constrained('perusahaan')->nullOnDelete();
            $t->foreignId('departemen_id')->nullable()->constrained('departemen')->nullOnDelete();
            $t->boolean('sematkan')->default(false);
            $t->boolean('wajib_baca')->default(false);
            $t->dateTime('terbit_pada')->nullable();
            $t->date('berakhir')->nullable();
            $t->foreignId('dibuat_oleh')->nullable()->constrained('users')->nullOnDelete();
            $t->string('lampiran')->nullable();
            $t->timestamps();
        });
        Schema::create('baca_pengumuman', function (Blueprint $t) {
            $t->id();
            $t->foreignId('pengumuman_id')->constrained('pengumuman')->cascadeOnDelete();
            $t->foreignId('karyawan_id')->constrained('karyawan')->cascadeOnDelete();
            $t->dateTime('dibaca_pada');
            $t->unique(['pengumuman_id', 'karyawan_id']);
            $t->timestamps();
        });
        Schema::create('survei', function (Blueprint $t) {
            $t->id();
            $t->string('judul');
            $t->text('uraian')->nullable();
            $t->string('jenis')->default('survei');
            $t->boolean('anonim')->default(true);
            $t->json('pertanyaan');
            $t->date('mulai');
            $t->date('selesai');
            $t->string('status')->default('draf');
            $t->integer('min_jawaban')->default(3);
            $t->timestamps();
        });
        Schema::create('ikut_survei', function (Blueprint $t) {
            $t->id();
            $t->foreignId('survei_id')->constrained('survei')->cascadeOnDelete();
            $t->foreignId('karyawan_id')->constrained('karyawan')->cascadeOnDelete();
            $t->unique(['survei_id', 'karyawan_id']);
            $t->timestamps();
        });
        Schema::create('jawaban_survei', function (Blueprint $t) {
            $t->id();
            $t->foreignId('survei_id')->constrained('survei')->cascadeOnDelete();
            $t->foreignId('departemen_id')->nullable()->constrained('departemen')->nullOnDelete();
            $t->foreignId('karyawan_id')->nullable()->constrained('karyawan')->nullOnDelete();
            $t->json('jawaban');
            $t->timestamps();
        });
        Schema::create('kiriman', function (Blueprint $t) {
            $t->id();
            $t->foreignId('karyawan_id')->constrained('karyawan')->cascadeOnDelete();
            $t->text('isi');
            $t->string('gambar')->nullable();
            $t->string('kelompok')->default('umum');
            $t->timestamps();
        });
        Schema::create('komentar', function (Blueprint $t) {
            $t->id();
            $t->foreignId('kiriman_id')->constrained('kiriman')->cascadeOnDelete();
            $t->foreignId('karyawan_id')->constrained('karyawan')->cascadeOnDelete();
            $t->text('isi');
            $t->timestamps();
        });
        Schema::create('suka', function (Blueprint $t) {
            $t->id();
            $t->foreignId('kiriman_id')->constrained('kiriman')->cascadeOnDelete();
            $t->foreignId('karyawan_id')->constrained('karyawan')->cascadeOnDelete();
            $t->unique(['kiriman_id', 'karyawan_id']);
            $t->timestamps();
        });
        Schema::create('hadiah', function (Blueprint $t) {
            $t->id();
            $t->string('nama');
            $t->integer('poin');
            $t->integer('stok')->default(0);
            $t->string('uraian')->nullable();
            $t->boolean('aktif')->default(true);
            $t->timestamps();
        });
        Schema::create('tukar_hadiah', function (Blueprint $t) {
            $t->id();
            $t->foreignId('hadiah_id')->constrained('hadiah')->cascadeOnDelete();
            $t->foreignId('karyawan_id')->constrained('karyawan')->cascadeOnDelete();
            $t->integer('poin');
            $t->string('status')->default('diajukan')->index();
            $t->timestamps();
        });
        Schema::create('suasana_hati', function (Blueprint $t) {
            $t->id();
            $t->foreignId('karyawan_id')->constrained('karyawan')->cascadeOnDelete();
            $t->date('tanggal');
            $t->integer('nilai');
            $t->string('catatan')->nullable();
            $t->unique(['karyawan_id', 'tanggal']);
            $t->timestamps();
        });
        Schema::create('tiket', function (Blueprint $t) {
            $t->id();
            $t->foreignId('karyawan_id')->constrained('karyawan')->cascadeOnDelete();
            $t->string('nomor');
            $t->string('kategori');
            $t->string('judul');
            $t->text('isi');
            $t->string('prioritas')->default('sedang');
            $t->string('status')->default('baru')->index();
            $t->foreignId('petugas_id')->nullable()->constrained('users')->nullOnDelete();
            $t->string('lampiran')->nullable();
            $t->dateTime('selesai_pada')->nullable();
            $t->integer('nilai')->nullable();
            $t->timestamps();
        });
        Schema::create('balasan_tiket', function (Blueprint $t) {
            $t->id();
            $t->foreignId('tiket_id')->constrained('tiket')->cascadeOnDelete();
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->text('isi');
            $t->boolean('internal')->default(false);
            $t->timestamps();
        });
        Schema::create('laporan_pelanggaran', function (Blueprint $t) {
            $t->id();
            $t->string('kode')->index();
            $t->string('sandi');
            $t->string('kategori');
            $t->text('isi');
            $t->string('lokasi')->nullable();
            $t->string('waktu_kejadian')->nullable();
            $t->string('lampiran')->nullable();
            $t->string('status')->default('diterima');
            $t->timestamps();
        });
        Schema::create('pesan_laporan', function (Blueprint $t) {
            $t->id();
            $t->foreignId('laporan_pelanggaran_id')->constrained('laporan_pelanggaran')->cascadeOnDelete();
            $t->boolean('dari_pelapor')->default(false);
            $t->text('isi');
            $t->timestamps();
        });
        Schema::create('artikel', function (Blueprint $t) {
            $t->id();
            $t->string('judul');
            $t->string('kategori')->default('kebijakan');
            $t->text('isi');
            $t->string('lampiran')->nullable();
            $t->string('versi')->default('1.0');
            $t->date('berlaku')->nullable();
            $t->boolean('wajib_setuju')->default(false);
            $t->boolean('terbit')->default(true);
            $t->timestamps();
        });
        Schema::create('setuju_artikel', function (Blueprint $t) {
            $t->id();
            $t->foreignId('artikel_id')->constrained('artikel')->cascadeOnDelete();
            $t->foreignId('karyawan_id')->constrained('karyawan')->cascadeOnDelete();
            $t->string('versi');
            $t->dateTime('disetujui_pada');
            $t->unique(['artikel_id', 'karyawan_id', 'versi']);
            $t->timestamps();
        });
        Schema::create('ruang', function (Blueprint $t) {
            $t->id();
            $t->string('nama');
            $t->foreignId('lokasi_id')->nullable()->constrained('lokasi')->nullOnDelete();
            $t->string('jenis')->default('ruang_rapat');
            $t->integer('kapasitas')->default(4);
            $t->string('fasilitas')->nullable();
            $t->boolean('aktif')->default(true);
            $t->timestamps();
        });
        Schema::create('pesan_ruang', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ruang_id')->constrained('ruang')->cascadeOnDelete();
            $t->foreignId('karyawan_id')->constrained('karyawan')->cascadeOnDelete();
            $t->dateTime('mulai');
            $t->dateTime('selesai');
            $t->string('keperluan');
            $t->integer('peserta')->default(1);
            $t->string('status')->default('dipesan');
            $t->timestamps();
        });
        Schema::create('tamu', function (Blueprint $t) {
            $t->id();
            $t->string('nama');
            $t->string('instansi')->nullable();
            $t->string('telepon')->nullable();
            $t->foreignId('bertemu_id')->nullable()->constrained('karyawan')->nullOnDelete();
            $t->string('keperluan')->nullable();
            $t->dateTime('datang')->nullable();
            $t->dateTime('pulang')->nullable();
            $t->string('nomor_kartu')->nullable();
            $t->string('status')->default('dijadwalkan');
            $t->timestamps();
        });
        Schema::create('kendaraan', function (Blueprint $t) {
            $t->id();
            $t->string('nama');
            $t->string('nomor_polisi');
            $t->string('jenis')->nullable();
            $t->foreignId('pengguna_id')->nullable()->constrained('karyawan')->nullOnDelete();
            $t->date('pajak_sampai')->nullable();
            $t->date('servis_berikut')->nullable();
            $t->integer('kilometer')->default(0);
            $t->string('status')->default('tersedia');
            $t->timestamps();
        });
        Schema::create('insiden_k3', function (Blueprint $t) {
            $t->id();
            $t->foreignId('karyawan_id')->nullable()->constrained('karyawan')->nullOnDelete();
            $t->dateTime('waktu');
            $t->string('tempat');
            $t->string('jenis')->default('nyaris_celaka');
            $t->string('tingkat')->default('ringan');
            $t->text('uraian');
            $t->text('tindakan')->nullable();
            $t->text('penyebab')->nullable();
            $t->integer('hari_hilang')->default(0);
            $t->boolean('lapor_bpjs')->default(false);
            $t->string('foto')->nullable();
            $t->string('status')->default('dilaporkan');
            $t->timestamps();
        });
        Schema::create('formulir', function (Blueprint $t) {
            $t->id();
            $t->string('nama');
            $t->text('uraian')->nullable();
            $t->json('kolom');
            $t->boolean('perlu_persetujuan')->default(true);
            $t->boolean('aktif')->default(true);
            $t->timestamps();
        });
        Schema::create('isian_formulir', function (Blueprint $t) {
            $t->id();
            $t->foreignId('formulir_id')->constrained('formulir')->cascadeOnDelete();
            $t->foreignId('karyawan_id')->constrained('karyawan')->cascadeOnDelete();
            $t->json('jawaban');
            $t->string('status')->default('diajukan')->index();
            $t->timestamps();
        });
        Schema::create('kas_kecil', function (Blueprint $t) {
            $t->id();
            $t->foreignId('perusahaan_id')->constrained('perusahaan')->cascadeOnDelete();
            $t->date('tanggal');
            $t->string('jenis')->default('keluar');
            $t->string('uraian');
            $t->bigInteger('jumlah');
            $t->string('kategori')->nullable();
            $t->string('bukti')->nullable();
            $t->foreignId('karyawan_id')->nullable()->constrained('karyawan')->nullOnDelete();
            $t->timestamps();
        });
        Schema::create('otomasi', function (Blueprint $t) {
            $t->id();
            $t->string('nama');
            $t->string('pemicu');
            $t->json('syarat')->nullable();
            $t->json('aksi');
            $t->boolean('aktif')->default(true);
            $t->dateTime('terakhir_jalan')->nullable();
            $t->integer('jumlah_jalan')->default(0);
            $t->timestamps();
        });
        Schema::create('webhook', function (Blueprint $t) {
            $t->id();
            $t->string('nama');
            $t->string('alamat');
            $t->json('peristiwa');
            $t->text('rahasia');
            $t->boolean('aktif')->default(true);
            $t->string('terakhir_status')->nullable();
            $t->dateTime('terakhir_kirim')->nullable();
            $t->timestamps();
        });
        Schema::create('token_api', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $t->string('nama');
            $t->string('sidik')->index();
            $t->json('kemampuan')->nullable();
            $t->string('jenis')->default('api');
            $t->string('perangkat')->nullable();
            $t->dateTime('terakhir_pakai')->nullable();
            $t->dateTime('kedaluwarsa')->nullable();
            $t->timestamps();
        });
        Schema::create('laporan_kustom', function (Blueprint $t) {
            $t->id();
            $t->string('nama');
            $t->string('sumber');
            $t->json('kolom');
            $t->json('saring')->nullable();
            $t->string('urut')->nullable();
            $t->string('kelompok')->nullable();
            $t->string('jadwal')->default('tidak');
            $t->string('penerima')->nullable();
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->dateTime('terakhir_kirim')->nullable();
            $t->timestamps();
        });
        Schema::create('pesan_keluar', function (Blueprint $t) {
            $t->id();
            $t->string('saluran');
            $t->string('tujuan');
            $t->string('judul')->nullable();
            $t->text('isi');
            $t->string('status')->default('menunggu')->index();
            $t->text('galat')->nullable();
            $t->dateTime('dikirim_pada')->nullable();
            $t->timestamps();
        });
        Schema::create('obrolan_ai', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $t->text('tanya');
            $t->text('jawab');
            $t->string('sumber')->default('bawaan');
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::disableForeignKeyConstraints();
        Schema::dropIfExists('obrolan_ai');
        Schema::dropIfExists('pesan_keluar');
        Schema::dropIfExists('laporan_kustom');
        Schema::dropIfExists('token_api');
        Schema::dropIfExists('webhook');
        Schema::dropIfExists('otomasi');
        Schema::dropIfExists('kas_kecil');
        Schema::dropIfExists('isian_formulir');
        Schema::dropIfExists('formulir');
        Schema::dropIfExists('insiden_k3');
        Schema::dropIfExists('kendaraan');
        Schema::dropIfExists('tamu');
        Schema::dropIfExists('pesan_ruang');
        Schema::dropIfExists('ruang');
        Schema::dropIfExists('setuju_artikel');
        Schema::dropIfExists('artikel');
        Schema::dropIfExists('pesan_laporan');
        Schema::dropIfExists('laporan_pelanggaran');
        Schema::dropIfExists('balasan_tiket');
        Schema::dropIfExists('tiket');
        Schema::dropIfExists('suasana_hati');
        Schema::dropIfExists('tukar_hadiah');
        Schema::dropIfExists('hadiah');
        Schema::dropIfExists('suka');
        Schema::dropIfExists('komentar');
        Schema::dropIfExists('kiriman');
        Schema::dropIfExists('jawaban_survei');
        Schema::dropIfExists('ikut_survei');
        Schema::dropIfExists('survei');
        Schema::dropIfExists('baca_pengumuman');
        Schema::dropIfExists('pengumuman');
    }
};
