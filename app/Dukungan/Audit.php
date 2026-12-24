<?php

namespace App\Dukungan;

use App\Models\AuditLog;
use Illuminate\Database\Eloquent\Model;

class Audit
{
    private const SAMAR = ['password', 'remember_token', 'totp_rahasia', 'kode_cadangan', 'token', 'sidik', 'sandi', 'rahasia', 'isi_rahasia'];

    public static function model(string $aksi, Model $m): void
    {
        // Pelapor anonim tidak boleh meninggalkan jejak akun, alamat IP, atau peramban.
        if (in_array($m->getTable(), ['laporan_pelanggaran', 'pesan_laporan'], true) && ! request()?->is('pelanggaran', 'pelanggaran/*')) {
            return;
        }
        $baru = $aksi === 'diubah' ? $m->getChanges() : ($aksi === 'dibuat' ? $m->getAttributes() : []);
        $lama = $aksi === 'dibuat' ? [] : ($aksi === 'dihapus' ? $m->getOriginal() : array_intersect_key($m->getRawOriginal(), $baru));
        unset($baru['updated_at'], $lama['updated_at'], $baru['created_at']);
        if ($aksi === 'diubah' && $baru === []) {
            return;
        }
        self::tulis($aksi, $m->getTable(), $m->getKey(), self::samarkan($m, $lama), self::samarkan($m, $baru));
    }

    public static function tulis(string $aksi, string $objek, ?int $id = null, ?array $sebelum = null, ?array $sesudah = null): void
    {
        AuditLog::create(['user_id' => auth()->id(), 'aksi' => $aksi, 'objek' => $objek, 'objek_id' => $id, 'sebelum' => $sebelum ?: null, 'sesudah' => $sesudah ?: null,
            'ip' => request()?->ip(), 'agen' => mb_substr((string) request()?->userAgent(), 0, 250)]);
    }

    private static function samarkan(Model $m, array $data): array
    {
        $enkripsi = array_keys(array_filter($m->getCasts(), fn ($c) => is_string($c) && str_starts_with($c, 'encrypted')));
        // Isi laporan pelanggaran tidak boleh meninggalkan jejak apa pun di audit.
        $semua = in_array($m->getTable(), ['laporan_pelanggaran', 'pesan_laporan'], true);
        foreach ($data as $k => $v) {
            if ($semua || in_array($k, self::SAMAR, true) || in_array($k, $enkripsi, true)) {
                $data[$k] = $v === null ? null : '••••';
            } elseif ($v instanceof \DateTimeInterface) {
                $data[$k] = $v->format('Y-m-d H:i:s');
            } elseif (is_string($v) && mb_strlen($v) > 500) {
                $data[$k] = mb_substr($v, 0, 500).'…';
            }
        }

        return $data;
    }
}
