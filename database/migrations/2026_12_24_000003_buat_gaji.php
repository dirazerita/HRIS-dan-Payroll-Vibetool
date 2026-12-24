<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('komponen_gaji', function (Blueprint $t) {
            $t->id();
            $t->string('kode');
            $t->string('nama');
            $t->string('jenis')->default('pendapatan');
            $t->string('sifat')->default('tetap');
            $t->string('cara')->default('nominal');
            $t->bigInteger('nominal')->default(0);
            $t->string('rumus')->nullable();
            $t->boolean('kena_pajak')->default(true);
            $t->boolean('dasar_bpjs')->default(false);
            $t->boolean('dasar_thr')->default(false);
            $t->boolean('prorata')->default(true);
            $t->boolean('untuk_semua')->default(false);
            $t->string('akun')->nullable();
            $t->integer('urutan')->default(0);
            $t->boolean('aktif')->default(true);
            $t->unique(['kode']);
            $t->timestamps();
        });
        Schema::create('komponen_karyawan', function (Blueprint $t) {
            $t->id();
            $t->foreignId('karyawan_id')->constrained('karyawan')->cascadeOnDelete();
            $t->foreignId('komponen_gaji_id')->constrained('komponen_gaji')->cascadeOnDelete();
            $t->bigInteger('nominal')->default(0);
            $t->date('mulai')->nullable();
            $t->date('selesai')->nullable();
            $t->timestamps();
        });
        Schema::create('periode_gaji', function (Blueprint $t) {
            $t->id();
            $t->foreignId('perusahaan_id')->constrained('perusahaan')->cascadeOnDelete();
            $t->foreignId('kelompok_gaji_id')->nullable()->constrained('kelompok_gaji')->nullOnDelete();
            $t->string('nama');
            $t->string('jenis')->default('gaji');
            $t->integer('tahun');
            $t->integer('bulan');
            $t->date('mulai');
            $t->date('selesai');
            $t->date('tanggal_bayar');
            $t->string('hari_raya')->nullable();
            $t->date('tanggal_acuan')->nullable();
            $t->decimal('kurs', 14, 4)->default(1);
            $t->string('status')->default('draf')->index();
            $t->dateTime('dihitung_pada')->nullable();
            $t->foreignId('diajukan_oleh')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('disetujui_oleh')->nullable()->constrained('users')->nullOnDelete();
            $t->dateTime('disetujui_pada')->nullable();
            $t->dateTime('dibayar_pada')->nullable();
            $t->foreignId('dibayar_oleh')->nullable()->constrained('users')->nullOnDelete();
            $t->string('bukti_bayar')->nullable();
            $t->boolean('terbit')->default(false);
            $t->boolean('simulasi')->default(false);
            $t->text('catatan')->nullable();
            $t->timestamps();
        });
        Schema::create('slip_gaji', function (Blueprint $t) {
            $t->id();
            $t->foreignId('periode_gaji_id')->constrained('periode_gaji')->cascadeOnDelete();
            $t->foreignId('karyawan_id')->constrained('karyawan')->cascadeOnDelete();
            $t->string('status_ptkp')->nullable();
            $t->string('metode_pajak')->nullable();
            $t->decimal('hari_kerja', 14, 4)->default(0);
            $t->decimal('hari_hadir', 14, 4)->default(0);
            $t->decimal('hari_alpa', 14, 4)->default(0);
            $t->decimal('hari_cuti', 14, 4)->default(0);
            $t->decimal('jam_lembur', 14, 4)->default(0);
            $t->bigInteger('pendapatan')->default(0);
            $t->bigInteger('potongan')->default(0);
            $t->bigInteger('bruto_pajak')->default(0);
            $t->bigInteger('iuran_pensiun')->default(0);
            $t->bigInteger('zakat')->default(0);
            $t->bigInteger('pph')->default(0);
            $t->bigInteger('pph_dtp')->default(0);
            $t->bigInteger('tunjangan_pajak')->default(0);
            $t->decimal('tarif_ter', 14, 4)->nullable();
            $t->boolean('masa_terakhir')->default(false);
            $t->bigInteger('bersih')->default(0);
            $t->bigInteger('biaya_perusahaan')->default(0);
            $t->boolean('ditahan')->default(false);
            $t->string('status_bayar')->default('belum');
            $t->json('hitungan')->nullable();
            $t->json('peringatan')->nullable();
            $t->dateTime('diterima_pada')->nullable();
            $t->unique(['periode_gaji_id', 'karyawan_id']);
            $t->timestamps();
        });
        Schema::create('slip_rincian', function (Blueprint $t) {
            $t->id();
            $t->foreignId('slip_gaji_id')->constrained('slip_gaji')->cascadeOnDelete();
            $t->string('kode');
            $t->string('nama');
            $t->string('jenis');
            $t->bigInteger('nominal');
            $t->boolean('kena_pajak')->default(false);
            $t->string('keterangan')->nullable();
            $t->integer('urutan')->default(0);
            $t->string('akun')->nullable();
            $t->timestamps();
        });
        Schema::create('penghasilan_lain', function (Blueprint $t) {
            $t->id();
            $t->foreignId('karyawan_id')->constrained('karyawan')->cascadeOnDelete();
            $t->string('jenis');
            $t->string('nama');
            $t->bigInteger('nominal');
            $t->boolean('kena_pajak')->default(true);
            $t->date('tanggal');
            $t->foreignId('periode_gaji_id')->nullable()->constrained('periode_gaji')->nullOnDelete();
            $t->string('status')->default('siap');
            $t->text('keterangan')->nullable();
            $t->timestamps();
        });
        Schema::create('hasil_borongan', function (Blueprint $t) {
            $t->id();
            $t->foreignId('karyawan_id')->constrained('karyawan')->cascadeOnDelete();
            $t->date('tanggal');
            $t->string('pekerjaan');
            $t->string('satuan')->nullable();
            $t->decimal('jumlah', 14, 4);
            $t->bigInteger('tarif');
            $t->bigInteger('total')->default(0);
            $t->foreignId('periode_gaji_id')->nullable()->constrained('periode_gaji')->nullOnDelete();
            $t->timestamps();
        });
        Schema::create('saldo_pajak_awal', function (Blueprint $t) {
            $t->id();
            $t->foreignId('karyawan_id')->constrained('karyawan')->cascadeOnDelete();
            $t->integer('tahun');
            $t->integer('bulan_terakhir');
            $t->bigInteger('bruto');
            $t->bigInteger('iuran_pensiun')->default(0);
            $t->bigInteger('zakat')->default(0);
            $t->bigInteger('pph')->default(0);
            $t->bigInteger('pph_dtp')->default(0);
            $t->unique(['karyawan_id', 'tahun']);
            $t->timestamps();
        });
        Schema::create('natura', function (Blueprint $t) {
            $t->id();
            $t->foreignId('karyawan_id')->constrained('karyawan')->cascadeOnDelete();
            $t->string('jenis');
            $t->string('nama');
            $t->date('tanggal');
            $t->bigInteger('nilai');
            $t->bigInteger('batas_bebas')->default(0);
            $t->bigInteger('kena_pajak')->default(0);
            $t->string('keterangan')->nullable();
            $t->foreignId('periode_gaji_id')->nullable()->constrained('periode_gaji')->nullOnDelete();
            $t->timestamps();
        });
        Schema::create('pinjaman', function (Blueprint $t) {
            $t->id();
            $t->foreignId('karyawan_id')->constrained('karyawan')->cascadeOnDelete();
            $t->string('jenis')->default('kasbon');
            $t->bigInteger('jumlah');
            $t->decimal('bunga_persen', 14, 4)->default(0);
            $t->integer('tenor')->default(1);
            $t->bigInteger('angsuran')->default(0);
            $t->date('mulai_potong');
            $t->text('alasan')->nullable();
            $t->string('status')->default('diajukan')->index();
            $t->bigInteger('sisa')->default(0);
            $t->date('dicairkan_pada')->nullable();
            $t->timestamps();
        });
        Schema::create('angsuran', function (Blueprint $t) {
            $t->id();
            $t->foreignId('pinjaman_id')->constrained('pinjaman')->cascadeOnDelete();
            $t->integer('ke');
            $t->date('jatuh_tempo');
            $t->bigInteger('jumlah');
            $t->string('status')->default('belum');
            $t->foreignId('periode_gaji_id')->nullable()->constrained('periode_gaji')->nullOnDelete();
            $t->timestamps();
        });
        Schema::create('jenis_klaim', function (Blueprint $t) {
            $t->id();
            $t->string('nama');
            $t->bigInteger('plafon_tahun')->default(0);
            $t->bigInteger('plafon_sekali')->default(0);
            $t->string('kelompok')->default('biaya');
            $t->boolean('perlu_struk')->default(true);
            $t->boolean('masuk_gaji')->default(true);
            $t->string('akun')->nullable();
            $t->boolean('aktif')->default(true);
            $t->timestamps();
        });
        Schema::create('klaim', function (Blueprint $t) {
            $t->id();
            $t->foreignId('karyawan_id')->constrained('karyawan')->cascadeOnDelete();
            $t->foreignId('jenis_klaim_id')->constrained('jenis_klaim')->cascadeOnDelete();
            $t->bigInteger('perjalanan_id')->nullable();
            $t->date('tanggal');
            $t->string('penjual')->nullable();
            $t->string('nomor_struk')->nullable();
            $t->bigInteger('jumlah');
            $t->bigInteger('disetujui')->default(0);
            $t->text('uraian')->nullable();
            $t->string('struk')->nullable();
            $t->string('sidik_struk')->nullable()->index();
            $t->json('tanda')->nullable();
            $t->string('status')->default('diajukan')->index();
            $t->foreignId('periode_gaji_id')->nullable()->constrained('periode_gaji')->nullOnDelete();
            $t->timestamps();
        });
        Schema::create('perjalanan_dinas', function (Blueprint $t) {
            $t->id();
            $t->foreignId('karyawan_id')->constrained('karyawan')->cascadeOnDelete();
            $t->string('tujuan');
            $t->date('mulai');
            $t->date('selesai');
            $t->text('keperluan');
            $t->string('transportasi')->nullable();
            $t->bigInteger('uang_harian')->default(0);
            $t->bigInteger('anggaran')->default(0);
            $t->bigInteger('uang_muka')->default(0);
            $t->bigInteger('realisasi')->default(0);
            $t->string('status')->default('diajukan')->index();
            $t->text('laporan')->nullable();
            $t->timestamps();
        });
        Schema::create('gaji_di_muka', function (Blueprint $t) {
            $t->id();
            $t->foreignId('karyawan_id')->constrained('karyawan')->cascadeOnDelete();
            $t->date('tanggal');
            $t->bigInteger('jumlah');
            $t->bigInteger('biaya')->default(0);
            $t->string('alasan')->nullable();
            $t->string('status')->default('diajukan')->index();
            $t->foreignId('periode_gaji_id')->nullable()->constrained('periode_gaji')->nullOnDelete();
            $t->timestamps();
        });
        Schema::create('siklus_merit', function (Blueprint $t) {
            $t->id();
            $t->string('nama');
            $t->integer('tahun');
            $t->bigInteger('anggaran')->default(0);
            $t->json('matriks');
            $t->string('status')->default('draf');
            $t->date('berlaku');
            $t->timestamps();
        });
        Schema::create('usulan_merit', function (Blueprint $t) {
            $t->id();
            $t->foreignId('siklus_merit_id')->constrained('siklus_merit')->cascadeOnDelete();
            $t->foreignId('karyawan_id')->constrained('karyawan')->cascadeOnDelete();
            $t->decimal('nilai_kinerja', 14, 4)->nullable();
            $t->bigInteger('gaji_lama')->default(0);
            $t->decimal('persen', 14, 4)->default(0);
            $t->bigInteger('gaji_baru')->default(0);
            $t->string('catatan')->nullable();
            $t->boolean('diterapkan')->default(false);
            $t->unique(['siklus_merit_id', 'karyawan_id']);
            $t->timestamps();
        });
        Schema::create('bukti_potong', function (Blueprint $t) {
            $t->id();
            $t->foreignId('karyawan_id')->constrained('karyawan')->cascadeOnDelete();
            $t->foreignId('perusahaan_id')->constrained('perusahaan')->cascadeOnDelete();
            $t->integer('tahun');
            $t->integer('bulan_awal');
            $t->integer('bulan_akhir');
            $t->string('nomor');
            $t->json('rincian');
            $t->boolean('terbit')->default(false);
            $t->unique(['karyawan_id', 'perusahaan_id', 'tahun', 'bulan_akhir']);
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::disableForeignKeyConstraints();
        Schema::dropIfExists('bukti_potong');
        Schema::dropIfExists('usulan_merit');
        Schema::dropIfExists('siklus_merit');
        Schema::dropIfExists('gaji_di_muka');
        Schema::dropIfExists('perjalanan_dinas');
        Schema::dropIfExists('klaim');
        Schema::dropIfExists('jenis_klaim');
        Schema::dropIfExists('angsuran');
        Schema::dropIfExists('pinjaman');
        Schema::dropIfExists('natura');
        Schema::dropIfExists('saldo_pajak_awal');
        Schema::dropIfExists('hasil_borongan');
        Schema::dropIfExists('penghasilan_lain');
        Schema::dropIfExists('slip_rincian');
        Schema::dropIfExists('slip_gaji');
        Schema::dropIfExists('periode_gaji');
        Schema::dropIfExists('komponen_karyawan');
        Schema::dropIfExists('komponen_gaji');
    }
};
