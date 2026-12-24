<?php

namespace App\Layanan;

use App\Dukungan\Lingkup;
use App\Models;
use App\Models\AlurPersetujuan;
use App\Models\Dasar;
use App\Models\Delegasi;
use App\Models\Karyawan;
use App\Models\Persetujuan;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Persetujuan bertingkat untuk semua jenis pengajuan. */
class AlurPengajuan
{
    /** jenis => [model, nama di layar, izin pengelola] */
    public const JENIS = [
        'cuti' => [Models\Cuti::class, 'Cuti dan izin', 'cuti'],
        'koreksi_absen' => [Models\KoreksiAbsen::class, 'Koreksi absen', 'kehadiran'],
        'lembur' => [Models\Lembur::class, 'Lembur', 'kehadiran'],
        'tukar_shift' => [Models\TukarShift::class, 'Tukar shift', 'kehadiran'],
        'lembar_waktu' => [Models\LembarWaktu::class, 'Lembar waktu', 'kehadiran'],
        'klaim' => [Models\Klaim::class, 'Klaim biaya', 'keuangan'],
        'pinjaman' => [Models\Pinjaman::class, 'Pinjaman', 'keuangan'],
        'perjalanan_dinas' => [Models\PerjalananDinas::class, 'Perjalanan dinas', 'keuangan'],
        'gaji_di_muka' => [Models\GajiDiMuka::class, 'Gaji di muka', 'keuangan'],
        'permintaan_tk' => [Models\PermintaanTk::class, 'Permintaan karyawan baru', 'rekrutmen'],
        'perubahan_data' => [Models\PerubahanData::class, 'Perubahan data diri', 'karyawan'],
        'pengunduran_diri' => [Models\PengunduranDiri::class, 'Pengunduran diri', 'karyawan'],
        'isian_formulir' => [Models\IsianFormulir::class, 'Formulir', 'operasional'],
        'tukar_hadiah' => [Models\TukarHadiah::class, 'Tukar hadiah', 'keterlibatan'],
        'minat_internal' => [Models\MinatInternal::class, 'Lamaran internal', 'rekrutmen'],
    ];

    public static function mulai(string $jenis, Dasar $objek): void
    {
        $alur = AlurPersetujuan::where('jenis', $jenis)->where('aktif', true)->first();
        $langkah = $alur?->langkah ?: [['penyetuju' => 'atasan'], ['penyetuju' => 'hr']];
        $pemohon = Karyawan::find($objek->karyawan_id);
        $sudah = [];
        $ke = 0;
        foreach ($langkah as $l) {
            if (! empty($l['minimal']) && (float) ($objek->jumlah ?? $objek->hari ?? $objek->anggaran ?? 0) < (float) $l['minimal']) {
                continue;
            }
            [$orang, $peran] = self::cariPenyetuju($l['penyetuju'], $pemohon);
            $kunci = $orang ? "k{$orang}" : ($peran ? "p{$peran}" : null);
            if ($kunci === null || isset($sudah[$kunci])) {
                continue;
            }
            $sudah[$kunci] = true;
            Persetujuan::create(['jenis' => $jenis, 'objek_id' => $objek->id, 'langkah' => ++$ke, 'penyetuju_id' => $orang, 'peran_id' => $peran,
                'eskalasi_pada' => $alur?->batas_jam ? now()->addHours($alur->batas_jam * $ke) : null]);
        }
        if ($ke === 0) {
            Persetujuan::create(['jenis' => $jenis, 'objek_id' => $objek->id, 'langkah' => 1, 'peran_id' => self::peranHr()]);
        }
        self::kabari($jenis, $objek);
    }

    private static function peranHr(): ?int
    {
        return Models\Peran::where('nama', 'HR')->value('id') ?? Models\Peran::where('lingkup', 'semua')->value('id');
    }

    /** @return array{0:?int,1:?int} */
    private static function cariPenyetuju(string $siapa, ?Karyawan $k): array
    {
        $id = match (true) {
            $siapa === 'atasan' => $k?->atasan_id,
            $siapa === 'atasan_atasan' => $k?->atasan?->atasan_id,
            $siapa === 'kepala_departemen' => $k?->departemen?->kepala_id,
            str_starts_with($siapa, 'karyawan:') => (int) substr($siapa, 9),
            default => null,
        };
        if ($id && $id !== $k?->id) {
            return [(int) $id, null];
        }
        if ($siapa === 'hr') {
            return [null, self::peranHr()];
        }
        if (str_starts_with($siapa, 'peran:')) {
            return [null, Models\Peran::where('nama', substr($siapa, 6))->value('id')];
        }

        return [null, null];
    }

    public static function langkahAktif(string $jenis, int $id): ?Persetujuan
    {
        return Persetujuan::where('jenis', $jenis)->where('objek_id', $id)->where('status', 'menunggu')->orderBy('langkah')->first();
    }

    public static function bolehMemutus(Persetujuan $p, User $u): bool
    {
        $aktif = self::langkahAktif($p->jenis, $p->objek_id);
        if (! $aktif || $aktif->id !== $p->id) {
            return false;
        }
        $objek = self::objek($p);
        if (! $objek || ($u->karyawan_id && $objek->karyawan_id === $u->karyawan_id)) {
            return false; // tidak ada yang menyetujui pengajuannya sendiri
        }
        if ($p->penyetuju_id) {
            if ($u->karyawan_id === $p->penyetuju_id) {
                return true;
            }

            return $u->karyawan_id && Delegasi::where('dari_id', $p->penyetuju_id)->where('ke_id', $u->karyawan_id)
                ->where('mulai', '<=', today()->toDateString())->where('selesai', '>=', today()->toDateString())->exists();
        }
        if ($p->peran_id !== $u->peran_id && ($u->peran?->izin['*'] ?? null) !== 'kelola') {
            return false;
        }

        return ! $objek->karyawan_id || Lingkup::boleh($u, $objek->karyawan_id);
    }

    public static function objek(Persetujuan $p): ?Dasar
    {
        return (self::JENIS[$p->jenis][0])::find($p->objek_id);
    }

    /** Semua langkah aktif yang bisa diputus pengguna ini. */
    public static function untuk(User $u): Collection
    {
        $delegasi = $u->karyawan_id ? Delegasi::where('ke_id', $u->karyawan_id)->where('mulai', '<=', today()->toDateString())->where('selesai', '>=', today()->toDateString())->pluck('dari_id')->all() : [];
        $q = Persetujuan::where('status', 'menunggu')
            ->whereNotExists(fn ($s) => $s->select(DB::raw(1))->from('persetujuan as lebih_awal')->whereColumn('lebih_awal.jenis', 'persetujuan.jenis')
                ->whereColumn('lebih_awal.objek_id', 'persetujuan.objek_id')->where('lebih_awal.status', 'menunggu')->whereColumn('lebih_awal.langkah', '<', 'persetujuan.langkah'));
        if (($u->peran?->izin['*'] ?? null) !== 'kelola') {
            $q->where(fn ($w) => $w->whereIn('penyetuju_id', [...$delegasi, (int) $u->karyawan_id])->orWhere('peran_id', $u->peran_id));
        } else {
            $q->where(fn ($w) => $w->whereIn('penyetuju_id', [...$delegasi, (int) $u->karyawan_id])->orWhereNotNull('peran_id'));
        }

        return $q->oldest('id')->limit(300)->get()->filter(fn ($p) => self::bolehMemutus($p, $u))->values();
    }

    public static function putuskan(Persetujuan $p, User $u, bool $setuju, ?string $catatan = null): void
    {
        if (! self::bolehMemutus($p, $u)) {
            throw ValidationException::withMessages(['keputusan' => 'Anda tidak bisa memutus pengajuan ini, atau sudah diputus orang lain.']);
        }
        if (! $setuju && blank($catatan)) {
            throw ValidationException::withMessages(['catatan' => 'Tulis alasan penolakan supaya karyawan tahu apa yang perlu diperbaiki.']);
        }
        if ($setuju && $p->jenis === 'tukar_shift' && ! self::objek($p)->setuju_rekan) {
            throw ValidationException::withMessages(['keputusan' => 'Rekan yang diajak bertukar belum setuju.']);
        }
        DB::transaction(function () use ($p, $u, $setuju, $catatan) {
            $diputus = Persetujuan::whereKey($p->id)->where('status', 'menunggu')->update(['status' => $setuju ? 'disetujui' : 'ditolak', 'diputus_oleh' => $u->id, 'catatan' => $catatan, 'diputus_pada' => now()]);
            if (! $diputus) {
                throw ValidationException::withMessages(['keputusan' => 'Pengajuan ini baru saja diputus orang lain.']);
            }
            $objek = self::objek($p);
            if (! $setuju) {
                Persetujuan::where('jenis', $p->jenis)->where('objek_id', $p->objek_id)->where('status', 'menunggu')->update(['status' => 'dilewati']);
                self::selesai($p->jenis, $objek, false, $catatan);
            } elseif (self::langkahAktif($p->jenis, $p->objek_id)) {
                self::kabari($p->jenis, $objek);
            } else {
                self::selesai($p->jenis, $objek, true, $catatan);
            }
        });
    }

    private static function selesai(string $jenis, Dasar $objek, bool $setuju, ?string $catatan): void
    {
        $objek->update(['status' => $setuju ? 'disetujui' : 'ditolak']);
        if ($setuju) {
            SetelahDisetujui::jalankan($jenis, $objek);
        }
        if ($objek->karyawan_id) {
            Pemberitahuan::kirim($objek->karyawan, self::JENIS[$jenis][1].($setuju ? ' disetujui' : ' ditolak'), $catatan ?: self::ringkas($jenis, $objek), "/saya/pengajuan/{$jenis}/{$objek->id}", true);
        }
        Otomasi::picu('pengajuan.'.($setuju ? 'disetujui' : 'ditolak'), ['jenis' => $jenis, 'id' => $objek->id, 'karyawan_id' => $objek->karyawan_id]);
    }

    private static function kabari(string $jenis, Dasar $objek): void
    {
        $p = self::langkahAktif($jenis, $objek->id);
        if (! $p) {
            return;
        }
        $judul = self::JENIS[$jenis][1].' menunggu keputusan';
        $isi = ($objek->karyawan?->nama ?? 'Karyawan').': '.self::ringkas($jenis, $objek);
        if ($p->penyetuju_id) {
            Pemberitahuan::kirim(Karyawan::find($p->penyetuju_id), $judul, $isi, '/persetujuan', true);
            foreach (Delegasi::where('dari_id', $p->penyetuju_id)->where('mulai', '<=', today()->toDateString())->where('selesai', '>=', today()->toDateString())->get() as $d) {
                Pemberitahuan::kirim($d->ke, $judul.' (delegasi)', $isi, '/persetujuan');
            }
        } else {
            User::where('peran_id', $p->peran_id)->where('aktif', true)->get()->each(fn ($u) => Pemberitahuan::kirim($u, $judul, $isi, '/persetujuan'));
        }
    }

    public static function batalkan(string $jenis, Dasar $objek): void
    {
        if ($objek->status !== 'diajukan') {
            throw ValidationException::withMessages(['status' => 'Hanya pengajuan yang belum diputus yang bisa dibatalkan.']);
        }
        Persetujuan::where('jenis', $jenis)->where('objek_id', $objek->id)->where('status', 'menunggu')->update(['status' => 'dilewati']);
        $objek->update(['status' => 'dibatalkan']);
    }

    /** Naikkan pengajuan yang melewati batas waktu ke langkah berikutnya, atau ke HR. */
    public static function eskalasi(): int
    {
        $n = 0;
        foreach (Persetujuan::where('status', 'menunggu')->whereNotNull('eskalasi_pada')->where('eskalasi_pada', '<', now())->get() as $p) {
            if (self::langkahAktif($p->jenis, $p->objek_id)?->id !== $p->id || $p->peran_id) {
                continue;
            }
            $p->update(['status' => 'dilewati', 'catatan' => 'Melewati batas waktu, dinaikkan otomatis']);
            if (! self::langkahAktif($p->jenis, $p->objek_id)) {
                Persetujuan::create(['jenis' => $p->jenis, 'objek_id' => $p->objek_id, 'langkah' => $p->langkah + 1, 'peran_id' => self::peranHr()]);
            }
            if ($o = self::objek($p)) {
                self::kabari($p->jenis, $o);
            }
            $n++;
        }

        return $n;
    }

    public static function ringkas(string $jenis, Dasar $o): string
    {
        return match ($jenis) {
            'cuti' => ($o->jenisCuti?->nama ?? 'Cuti').', '.tgl($o->mulai).($o->mulai->ne($o->selesai) ? ' sampai '.tgl($o->selesai) : '').' ('.angka($o->hari).' hari)',
            'koreksi_absen' => tgl($o->tanggal).', masuk '.($o->masuk ?: '-').', pulang '.($o->pulang ?: '-'),
            'lembur' => tgl($o->tanggal).", {$o->mulai} sampai {$o->selesai} (".angka($o->jam).' jam)',
            'tukar_shift' => tgl($o->tanggal).' dengan '.$o->dengan?->nama.' '.tgl($o->tanggal_ganti),
            'lembar_waktu' => tgl($o->tanggal).', '.angka($o->jam).' jam'.($o->proyek ? ' di '.$o->proyek->nama : ''),
            'klaim' => ($o->jenisKlaim?->nama ?? 'Klaim').' '.rp($o->jumlah).', '.tgl($o->tanggal),
            'pinjaman' => rp($o->jumlah)." dicicil {$o->tenor} kali",
            'perjalanan_dinas' => $o->tujuan.', '.tgl($o->mulai).' sampai '.tgl($o->selesai).', anggaran '.rp($o->anggaran),
            'gaji_di_muka' => rp($o->jumlah),
            'permintaan_tk' => $o->jumlah.' orang untuk '.($o->jabatan?->nama ?? 'jabatan baru'),
            'perubahan_data' => count($o->perubahan ?? []).' data diri diubah',
            'pengunduran_diri' => 'Hari terakhir '.tgl($o->tanggal_terakhir),
            'isian_formulir' => $o->formulir?->nama ?? 'Formulir',
            'tukar_hadiah' => ($o->hadiah?->nama ?? 'Hadiah')." ({$o->poin} poin)",
            'minat_internal' => $o->lowongan?->judul ?? 'Lowongan',
            default => '',
        };
    }
}
