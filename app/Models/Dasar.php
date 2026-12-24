<?php

namespace App\Models;

use App\Dukungan\Audit;
use Illuminate\Database\Eloquent\Model;

/** Induk semua model: catatan perubahan otomatis dan pemicu webhook/otomasi. */
abstract class Dasar extends Model
{
    protected $guarded = ['id'];

    /** Tabel ramai atau yang sudah berupa catatan, tidak masuk audit. */
    private const TANPA_AUDIT = ['audit_log', 'notifikasi', 'jejak_lokasi', 'catatan_absen', 'slip_rincian', 'pesan_keluar', 'obrolan_ai', 'baca_pengumuman', 'suka', 'ikut_survei', 'jawaban_survei', 'suasana_hati'];

    protected static function booted(): void
    {
        static::created(function (self $m) {
            $m->catat('dibuat');
            $m->muatBawaan();
        });
        static::updated(fn (self $m) => $m->catat('diubah'));
        static::deleted(fn (self $m) => $m->catat('dihapus'));
    }

    /** Nilai bawaan kolom diisi basis data; muat supaya langsung bisa dipakai setelah create(). */
    private function muatBawaan(): void
    {
        if (! in_array($this->getTable(), self::TANPA_AUDIT, true) && $b = $this->newQueryWithoutScopes()->toBase()->find($this->getKey())) {
            $this->setRawAttributes((array) $b);
        }
    }

    private function catat(string $aksi): void
    {
        if (! in_array($this->getTable(), self::TANPA_AUDIT, true)) {
            Audit::model($aksi, $this);
        }
    }

    protected function serializeDate(\DateTimeInterface $date): string
    {
        return $date->format('Y-m-d H:i:s');
    }
}
