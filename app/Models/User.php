<?php

namespace App\Models;

use App\Dukungan\Audit;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;

class User extends Authenticatable
{
    protected $guarded = ['id'];

    protected $hidden = ['password', 'remember_token', 'totp_rahasia', 'kode_cadangan'];

    protected function casts(): array
    {
        return ['password' => 'hashed', 'perusahaan_akses' => 'array', 'aktif' => 'boolean', 'totp_aktif' => 'boolean', 'totp_rahasia' => 'encrypted', 'kode_cadangan' => 'encrypted:array',
            'wajib_ganti_sandi' => 'boolean', 'masuk_terakhir' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::created(fn (self $m) => Audit::model('dibuat', $m));
        static::updated(function (self $m) {
            if (array_diff(array_keys($m->getChanges()), ['remember_token', 'masuk_terakhir', 'updated_at'])) {
                Audit::model('diubah', $m);
            }
        });
        static::deleted(fn (self $m) => Audit::model('dihapus', $m));
    }

    public function peran(): BelongsTo
    {
        return $this->belongsTo(Peran::class);
    }

    public function karyawan(): BelongsTo
    {
        return $this->belongsTo(Karyawan::class);
    }

    public function notifikasi(): HasMany
    {
        return $this->hasMany(Notifikasi::class)->latest('id');
    }

    /** @param string $tingkat lihat | kelola */
    public function bisa(string $izin, string $tingkat = 'lihat'): bool
    {
        $punya = $this->peran?->izin ?? [];
        $nilai = $punya['*'] ?? $punya[$izin] ?? null;

        return $nilai === 'kelola' || ($nilai === 'lihat' && $tingkat === 'lihat');
    }

    public function lingkup(): string
    {
        return $this->peran?->lingkup ?? 'sendiri';
    }

    /** Punya akses ke ruang kerja HR, bukan hanya halaman karyawan. */
    public function pengelola(): bool
    {
        return $this->lingkup() !== 'sendiri' && ($this->peran?->izin ?? []) !== [];
    }
}
