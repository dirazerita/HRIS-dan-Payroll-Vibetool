<?php

namespace App\Layanan;

use App\Models\Karyawan;
use App\Models\Notifikasi;
use App\Models\Pengaturan;
use App\Models\PesanKeluar;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Throwable;

/** Kabar di dalam aplikasi, ditambah antrean email dan WhatsApp bila kuncinya sudah diisi. */
class Pemberitahuan
{
    public static function kirim(User|Karyawan|null $kepada, string $judul, ?string $isi = null, ?string $tautan = null, bool $keLuar = false): void
    {
        if ($kepada === null) {
            return;
        }
        $user = $kepada instanceof User ? $kepada : User::where('karyawan_id', $kepada->id)->where('aktif', true)->first();
        $karyawan = $kepada instanceof Karyawan ? $kepada : $kepada->karyawan;
        if ($user) {
            Notifikasi::create(['user_id' => $user->id, 'judul' => mb_substr($judul, 0, 190), 'isi' => $isi, 'tautan' => $tautan]);
        }
        if ($keLuar) {
            $email = $user?->email ?? $karyawan?->email;
            if ($email && Pengaturan::nyala('email_aktif')) {
                PesanKeluar::create(['saluran' => 'email', 'tujuan' => $email, 'judul' => $judul, 'isi' => trim($isi.($tautan ? "\n\n".url($tautan) : ''))]);
            }
            if ($karyawan?->telepon && Pengaturan::nyala('wa_aktif')) {
                PesanKeluar::create(['saluran' => 'wa', 'tujuan' => $karyawan->telepon, 'judul' => $judul, 'isi' => trim("*{$judul}*\n{$isi}".($tautan ? "\n".url($tautan) : ''))]);
            }
        }
    }

    /** Semua pengguna yang punya izin kelola tertentu. */
    public static function kePengelola(string $izin, string $judul, ?string $isi = null, ?string $tautan = null, ?int $perusahaanId = null): void
    {
        User::with('peran')->where('aktif', true)->get()
            ->filter(fn (User $u) => $u->lingkup() === 'semua' && $u->bisa($izin, 'kelola') && (! $u->perusahaan_akses || ! $perusahaanId || in_array($perusahaanId, $u->perusahaan_akses)))
            ->each(fn (User $u) => self::kirim($u, $judul, $isi, $tautan));
    }

    /** Dipanggil penjadwal. Pesan tidak pernah dikirim selama saluran belum dinyalakan. */
    public static function kirimAntrean(int $maks = 50): array
    {
        $hasil = ['terkirim' => 0, 'gagal' => 0];
        foreach (PesanKeluar::where('status', 'menunggu')->oldest('id')->limit($maks)->get() as $p) {
            if (! Pengaturan::nyala($p->saluran === 'email' ? 'email_aktif' : 'wa_aktif')) {
                continue;
            }
            try {
                $p->saluran === 'email' ? self::email($p) : self::wa($p);
                $p->update(['status' => 'terkirim', 'dikirim_pada' => now(), 'galat' => null]);
                $hasil['terkirim']++;
            } catch (Throwable $e) {
                $p->update(['status' => 'gagal', 'galat' => mb_substr($e->getMessage(), 0, 500)]);
                $hasil['gagal']++;
            }
        }

        return $hasil;
    }

    private static function email(PesanKeluar $p): void
    {
        config(['mail.default' => app()->runningUnitTests() ? 'array' : 'smtp', 'mail.mailers.smtp.host' => Pengaturan::ambil('email_host'), 'mail.mailers.smtp.port' => (int) Pengaturan::ambil('email_port', '587'),
            'mail.mailers.smtp.username' => Pengaturan::ambil('email_pengguna'), 'mail.mailers.smtp.password' => Pengaturan::ambil('email_sandi'),
            'mail.from.address' => Pengaturan::ambil('email_pengirim') ?: Pengaturan::ambil('email_pengguna'), 'mail.from.name' => Pengaturan::ambil('nama_aplikasi')]);
        Mail::raw($p->isi, fn ($m) => $m->to($p->tujuan)->subject($p->judul));
    }

    private static function wa(PesanKeluar $p): void
    {
        $token = Pengaturan::ambil('wa_token') ?: throw new \RuntimeException('Token WhatsApp belum diisi.');
        $nomor = preg_replace('/^0/', '62', preg_replace('/\D/', '', $p->tujuan));
        if (Pengaturan::ambil('wa_penyedia') === 'cloud_api') {
            $id = Pengaturan::ambil('wa_nomor_id') ?: throw new \RuntimeException('ID nomor WhatsApp Cloud API belum diisi.');
            Http::withToken($token)->timeout(15)->post("https://graph.facebook.com/v21.0/{$id}/messages", ['messaging_product' => 'whatsapp', 'to' => $nomor, 'type' => 'text', 'text' => ['body' => $p->isi]])->throw();

            return;
        }
        $r = Http::withHeaders(['Authorization' => $token])->asForm()->timeout(15)->post('https://api.fonnte.com/send', ['target' => $nomor, 'message' => $p->isi])->throw();
        if ($r->json('status') === false) {
            throw new \RuntimeException((string) ($r->json('reason') ?? 'Ditolak penyedia WhatsApp.'));
        }
    }
}
