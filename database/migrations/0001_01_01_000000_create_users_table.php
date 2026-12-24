<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('peran', function (Blueprint $t) {
            $t->id();
            $t->string('nama')->unique();
            $t->string('keterangan')->nullable();
            $t->json('izin');
            $t->string('lingkup')->default('sendiri'); // semua | tim | sendiri
            $t->boolean('bawaan')->default(false);
            $t->timestamps();
        });
        Schema::create('users', function (Blueprint $t) {
            $t->id();
            $t->string('nama');
            $t->string('email')->unique();
            $t->string('password');
            $t->foreignId('peran_id')->constrained('peran');
            $t->unsignedBigInteger('karyawan_id')->nullable()->unique();
            $t->json('perusahaan_akses')->nullable();
            $t->boolean('aktif')->default(true);
            $t->text('totp_rahasia')->nullable();
            $t->boolean('totp_aktif')->default(false);
            $t->text('kode_cadangan')->nullable();
            $t->boolean('wajib_ganti_sandi')->default(false);
            $t->string('bahasa', 5)->default('id');
            $t->timestamp('masuk_terakhir')->nullable();
            $t->rememberToken();
            $t->timestamps();
        });
        Schema::create('password_reset_tokens', function (Blueprint $t) {
            $t->string('email')->primary();
            $t->string('token');
            $t->timestamp('created_at')->nullable();
        });
        Schema::create('sessions', function (Blueprint $t) {
            $t->string('id')->primary();
            $t->foreignId('user_id')->nullable()->index();
            $t->string('ip_address', 45)->nullable();
            $t->text('user_agent')->nullable();
            $t->longText('payload');
            $t->integer('last_activity')->index();
        });
    }

    public function down(): void
    {
        foreach (['sessions', 'password_reset_tokens', 'users', 'peran'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
