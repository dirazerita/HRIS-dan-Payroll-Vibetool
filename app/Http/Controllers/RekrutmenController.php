<?php

namespace App\Http\Controllers;

use App\Dukungan\Lingkup;
use App\Layanan\Otomasi;
use App\Layanan\Pemberitahuan;
use App\Layanan\PenilaiCv;
use App\Models\HasilTes;
use App\Models\Karyawan;
use App\Models\Lamaran;
use App\Models\Lowongan;
use App\Models\Pelamar;
use App\Models\Penawaran;
use App\Models\Pengaturan;
use App\Models\PesanKeluar;
use App\Models\Tes;
use App\Models\Wawancara;
use App\Modul\Pengait;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class RekrutmenController extends Controller
{
    public const TAHAP = ['masuk' => 'Lamaran masuk', 'disaring' => 'Disaring', 'tes' => 'Tes', 'wawancara' => 'Wawancara', 'penawaran' => 'Penawaran', 'diterima' => 'Diterima', 'ditolak' => 'Ditolak'];

    private function lamaran(): Builder
    {
        $this->harus('rekrutmen');
        $a = $this->u()->perusahaan_akses;

        return Lamaran::with('pelamar', 'lowongan')->when($a, fn ($q) => $q->whereHas('lowongan', fn ($w) => $w->whereIn('perusahaan_id', $a)));
    }

    public function papan(Request $r)
    {
        $low = Lingkup::terapkan(Lowongan::withCount('lamaran'), $this->u())->latest('id')->get();
        $q = $this->lamaran()->when($r->query('lowongan_id'), fn ($w, $l) => $w->where('lowongan_id', $l))->when($r->query('cari'), fn ($w, $c) => $w->whereHas('pelamar', fn ($p) => $p->where('nama', 'like', '%'.addcslashes($c, '%_\\').'%')));

        return view('rekrutmen.papan', ['tahap' => self::TAHAP, 'lamaran' => $q->where(fn ($w) => $w->whereNotIn('tahap', ['diterima', 'ditolak'])->orWhere('updated_at', '>=', now()->subDays(60)))->orderByDesc('skor')->latest('id')->limit(500)->get()->groupBy('tahap'), 'lowongan' => $low, 'kelola' => $this->u()->bisa('rekrutmen', 'kelola')]);
    }

    public function pindah(Request $r, int $id)
    {
        $this->harus('rekrutmen', 'kelola');
        $l = $this->lamaran()->findOrFail($id);
        $d = $r->validate(['tahap' => 'required|in:'.implode(',', array_keys(self::TAHAP)), 'alasan_tolak' => 'nullable|string|max:500']);
        if ($d['tahap'] === 'diterima' && ! $l->karyawan_id && ! Penawaran::where('lamaran_id', $id)->where('status', 'diterima')->exists()) {
            throw ValidationException::withMessages(['tahap' => 'Pelamar masuk tahap Diterima setelah penawarannya disetujui pelamar, atau lewat tombol Jadikan karyawan.']);
        }
        $l->update(['tahap' => $d['tahap'], 'masuk_tahap_pada' => now(), 'alasan_tolak' => $d['alasan_tolak'] ?? $l->alasan_tolak]);

        return $r->expectsJson() ? response()->json(['ok' => true]) : back()->with('ok', 'Tahap diubah.');
    }

    public function lihat(int $id)
    {
        $l = $this->lamaran()->with('lowongan.jabatan', 'perujuk')->findOrFail($id);

        return view('rekrutmen.lihat', ['l' => $l, 'tahap' => self::TAHAP, 'kelola' => $this->u()->bisa('rekrutmen', 'kelola'), 'wawancara' => Wawancara::with('pewawancara')->where('lamaran_id', $id)->orderBy('waktu')->get(), 'hasil' => HasilTes::with('tes')->where('lamaran_id', $id)->get(), 'penawaran' => Penawaran::where('lamaran_id', $id)->latest('id')->get(),
            'tes' => Tes::where('aktif', true)->pluck('nama', 'id'), 'orang' => Karyawan::where('status', 'aktif')->orderBy('nama')->pluck('nama', 'id'), 'lain' => Lamaran::with('lowongan')->where('pelamar_id', $l->pelamar_id)->where('id', '!=', $id)->get()]);
    }

    public function catat(Request $r, int $id)
    {
        $this->harus('rekrutmen', 'kelola');
        $this->lamaran()->findOrFail($id)->update($r->validate(['catatan' => 'nullable|string|max:10000']));

        return back()->with('ok', 'Catatan disimpan.');
    }

    public function nilaiUlang(int $id)
    {
        $this->harus('rekrutmen', 'kelola');
        PenilaiCv::nilai($this->lamaran()->findOrFail($id));

        return back()->with('ok', 'Skor dihitung ulang.');
    }

    private function kabariPelamar(Lamaran $l, string $judul, string $isi): string
    {
        if (Pengaturan::nyala('email_aktif')) {
            PesanKeluar::create(['saluran' => 'email', 'tujuan' => $l->pelamar->email, 'judul' => $judul, 'isi' => $isi]);

            return ' Email ke pelamar masuk antrean.';
        }

        return ' Email belum diaktifkan, jadi salin tautannya dan kirim sendiri ke pelamar.';
    }

    public function jadwalkan(Request $r, int $id)
    {
        $this->harus('rekrutmen', 'kelola');
        $l = $this->lamaran()->findOrFail($id);
        $d = $r->validate(['waktu' => 'required|date|after:now', 'durasi_menit' => 'required|integer|between:10,480', 'cara' => 'required|in:tatap_muka,video,telepon', 'tempat' => 'nullable|string|max:190', 'pewawancara_id' => 'required|exists:karyawan,id']);
        $m = Carbon::parse($d['waktu']);
        $bentrok = Wawancara::where('pewawancara_id', $d['pewawancara_id'])->where('status', 'terjadwal')->whereBetween('waktu', [$m->copy()->subHours(8), $m->copy()->addHours(8)])->get()->first(fn ($w) => $w->waktu->lt($m->copy()->addMinutes((int) $d['durasi_menit'])) && $w->waktu->copy()->addMinutes($w->durasi_menit)->gt($m));
        if ($bentrok) {
            throw ValidationException::withMessages(['waktu' => 'Pewawancara sudah punya wawancara pada '.tgl_jam($bentrok->waktu).'.']);
        }
        $w = Wawancara::create([...$d, 'lamaran_id' => $id, 'status' => 'terjadwal']);
        if (in_array($l->tahap, ['masuk', 'disaring', 'tes'], true)) {
            $l->update(['tahap' => 'wawancara', 'masuk_tahap_pada' => now()]);
        }
        Pemberitahuan::kirim(Karyawan::find($d['pewawancara_id']), "Wawancara {$l->pelamar->nama}", tgl_jam($w->waktu).', '.$l->lowongan->judul, "/rekrutmen/{$id}", true);

        return back()->with('ok', 'Wawancara dijadwalkan.'.$this->kabariPelamar($l, 'Undangan wawancara '.$l->lowongan->judul, "Halo {$l->pelamar->nama},\n\nAnda diundang wawancara pada ".tgl_jam($w->waktu)." ({$d['durasi_menit']} menit), ".str_replace('_', ' ', $d['cara']).($d['tempat'] ? " di {$d['tempat']}" : '').'.'));
    }

    public function nilaiWawancara(Request $r, int $id)
    {
        $w = Wawancara::findOrFail($id);
        $this->lamaran()->findOrFail($w->lamaran_id);
        abort_unless($this->u()->bisa('rekrutmen', 'kelola') || $w->pewawancara_id === $this->u()->karyawan_id, 403);
        $d = $r->validate(['n' => 'required|array:keahlian,komunikasi,sikap,pengalaman', 'n.*' => 'required|integer|between:1,5', 'rekomendasi' => 'required|in:lanjut,ragu,tolak', 'catatan' => 'nullable|string|max:5000']);
        $w->update(['nilai' => $d['n'], 'rekomendasi' => $d['rekomendasi'], 'catatan' => $d['catatan'] ?? null, 'status' => 'selesai']);

        return back()->with('ok', 'Penilaian wawancara disimpan.');
    }

    /** Berkas .ics supaya jadwal bisa dibuka di kalender apa pun. */
    public function ics(int $id)
    {
        $w = Wawancara::findOrFail($id);
        $l = $this->lamaran()->findOrFail($w->lamaran_id);
        $f = fn ($t) => $t->copy()->utc()->format('Ymd\THis\Z');
        $b = fn (string $t) => str_replace(['\\', ';', ',', "\r", "\n"], ['\\\\', '\;', '\,', '', '\n'], $t);

        return response(implode("\r\n", ['BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//Vibetool//HRIS//ID', 'BEGIN:VEVENT', "UID:wawancara-{$w->id}@".parse_url(config('app.url'), PHP_URL_HOST), 'DTSTAMP:'.$f(now()), 'DTSTART:'.$f($w->waktu), 'DTEND:'.$f($w->waktu->copy()->addMinutes($w->durasi_menit)),
            'SUMMARY:'.$b("Wawancara {$l->pelamar->nama}, {$l->lowongan->judul}"), 'LOCATION:'.$b((string) $w->tempat), 'END:VEVENT', 'END:VCALENDAR', '']), 200, ['Content-Type' => 'text/calendar; charset=utf-8', 'Content-Disposition' => 'attachment; filename="wawancara.ics"']);
    }

    public function kirimTes(Request $r, int $id)
    {
        $this->harus('rekrutmen', 'kelola');
        $l = $this->lamaran()->findOrFail($id);
        $t = Tes::where('aktif', true)->findOrFail($r->validate(['tes_id' => 'required|integer'])['tes_id']);
        $h = HasilTes::firstOrCreate(['tes_id' => $t->id, 'lamaran_id' => $id], ['token' => Str::random(40)]);
        if (in_array($l->tahap, ['masuk', 'disaring'], true)) {
            $l->update(['tahap' => 'tes', 'masuk_tahap_pada' => now()]);
        }

        return back()->with('ok', 'Tes disiapkan.'.$this->kabariPelamar($l, "Tes {$t->nama}", "Halo {$l->pelamar->nama},\n\nKerjakan tes ini dalam {$t->durasi_menit} menit setelah dibuka:\n".url("/tes/{$h->token}")));
    }

    public function tawarkan(Request $r, int $id)
    {
        $this->harus('rekrutmen', 'kelola');
        $l = $this->lamaran()->findOrFail($id);
        $d = $r->validate(['gaji_pokok' => 'required|integer|min:1', 'tunjangan' => 'nullable|integer|min:0', 'mulai_kerja' => 'required|date|after_or_equal:today', 'berlaku_sampai' => 'required|date|after_or_equal:today', 'status_kerja' => 'required|in:PKWT,PKWTT,Harian,Magang', 'catatan' => 'nullable|string|max:5000']);
        Penawaran::where('lamaran_id', $id)->where('status', 'terkirim')->update(['status' => 'dibatalkan']);
        $p = Penawaran::create([...$d, 'tunjangan' => $d['tunjangan'] ?? 0, 'lamaran_id' => $id, 'status' => 'terkirim', 'token' => Str::random(40)]);
        $l->update(['tahap' => 'penawaran', 'masuk_tahap_pada' => now()]);

        return back()->with('ok', 'Penawaran dibuat.'.$this->kabariPelamar($l, 'Penawaran kerja '.$l->lowongan->judul, "Halo {$l->pelamar->nama},\n\nKami menawarkan posisi {$l->lowongan->judul}. Baca dan jawab di:\n".url("/penawaran/{$p->token}")));
    }

    public function terima(Request $r, int $id)
    {
        $this->harus('rekrutmen', 'kelola');
        $this->harus('karyawan', 'kelola');
        $l = $this->lamaran()->with('lowongan')->findOrFail($id);
        abort_if($l->karyawan_id, 422, 'Pelamar ini sudah menjadi karyawan.');
        $d = $r->validate(['nik_karyawan' => 'required|string|max:50|unique:karyawan,nik_karyawan', 'tanggal_masuk' => 'required|date']);
        $p = Penawaran::where('lamaran_id', $id)->where('status', 'diterima')->latest('id')->first();
        $k = DB::transaction(function () use ($l, $d, $p) {
            $k = Karyawan::create(['perusahaan_id' => $l->lowongan->perusahaan_id, 'nik_karyawan' => $d['nik_karyawan'], 'nama' => $l->pelamar->nama, 'email' => $l->pelamar->email, 'telepon' => $l->pelamar->telepon, 'departemen_id' => $l->lowongan->departemen_id, 'jabatan_id' => $l->lowongan->jabatan_id, 'status_kerja' => $p?->status_kerja ?? $l->lowongan->jenis_kerja ?? 'PKWT', 'tanggal_masuk' => $d['tanggal_masuk'], 'gaji_pokok' => $p?->gaji_pokok ?? 0, 'status' => 'aktif']);
            $l->update(['tahap' => 'diterima', 'karyawan_id' => $k->id, 'masuk_tahap_pada' => now()]);
            Pengait::sesudahSimpan('karyawan', $k, true);
            if (Lamaran::where('lowongan_id', $l->lowongan_id)->where('tahap', 'diterima')->count() >= $l->lowongan->kuota) {
                $l->lowongan->update(['status' => 'ditutup']);
            }

            return $k;
        });

        return redirect("/karyawan/{$k->id}")->with('ok', "{$k->nama} sekarang karyawan. Lengkapi data pajak, BPJS, dan rekeningnya.");
    }

    // ---- Halaman publik ----

    private static function tayang()
    {
        return Lowongan::with('perusahaan', 'departemen')->where('status', 'tayang')->where(fn ($q) => $q->whereNull('tutup')->orWhere('tutup', '>=', today()->toDateString()));
    }

    public function karier(Request $r)
    {
        $c = trim((string) $r->query('cari'));

        return view('publik.karier', ['daftar' => self::tayang()->when($c !== '', fn ($q) => $q->where(fn ($w) => $w->where('judul', 'like', '%'.addcslashes($c, '%_\\').'%')->orWhere('lokasi', 'like', '%'.addcslashes($c, '%_\\').'%')))->latest('id')->get()]);
    }

    public function lihatKarier(string $slug)
    {
        return view('publik.lowongan', ['l' => self::tayang()->where('slug', $slug)->firstOrFail()]);
    }

    /** Umpan XML untuk situs pencari kerja (format Indeed). */
    public function umpan()
    {
        $x = new \SimpleXMLElement('<?xml version="1.0" encoding="utf-8"?><source/>');
        $x->addChild('publisher', htmlspecialchars((string) Pengaturan::ambil('nama_aplikasi')));
        foreach (self::tayang()->latest('id')->limit(500)->get() as $l) {
            $j = $x->addChild('job');
            foreach (['title' => $l->judul, 'date' => $l->created_at->toRfc2822String(), 'referencenumber' => (string) $l->id, 'url' => url("/karier/{$l->slug}"), 'company' => $l->perusahaan->nama, 'city' => (string) $l->lokasi, 'country' => 'ID', 'description' => $l->uraian."\n\n".$l->syarat] as $k => $v) {
                $j->addChild($k, htmlspecialchars($v));
            }
        }

        return response($x->asXML(), 200, ['Content-Type' => 'application/xml']);
    }

    public function lamar(Request $r, string $slug)
    {
        $l = self::tayang()->where('slug', $slug)->firstOrFail();
        if ($r->filled('situs_web')) { // kolom jebakan untuk robot
            return redirect('/karier')->with('ok', 'Lamaran terkirim.');
        }
        $d = $r->validate(['nama' => 'required|string|max:190', 'email' => 'required|email|max:190', 'telepon' => 'required|string|max:30', 'kota' => 'nullable|string|max:100', 'pendidikan' => 'required|string|max:190', 'pengalaman_tahun' => 'required|integer|between:0,60', 'keahlian' => 'nullable|string|max:3000', 'ringkasan' => 'nullable|string|max:5000', 'tautan' => 'nullable|url:https,http|max:300', 'gaji_harapan' => 'nullable|integer|min:0|max:9999999999',
            'cv' => 'required|file|max:5120|mimes:pdf,doc,docx', 'kode_rujukan' => 'nullable|string|max:50', 'setuju' => 'accepted', 'bank_talenta' => 'nullable|boolean'], ['setuju.accepted' => 'Centang persetujuan pemrosesan data pribadi untuk mengirim lamaran.'], ['cv' => 'berkas CV', 'pengalaman_tahun' => 'pengalaman']);
        if (! RateLimiter::attempt('lamar:'.$r->ip(), 10, fn () => true, 3600)) {
            return back()->withInput()->with('gagal', 'Terlalu banyak lamaran dari jaringan ini. Coba lagi satu jam lagi.');
        }
        $email = Str::lower($d['email']);
        if (Lamaran::where('lowongan_id', $l->id)->whereHas('pelamar', fn ($q) => $q->where('email', $email))->exists()) {
            throw ValidationException::withMessages(['email' => 'Lamaran dengan email ini sudah kami terima untuk lowongan ini.']);
        }
        $jalur = $r->file('cv')->store('unggahan/pelamar', 'local');
        $x = DB::transaction(function () use ($d, $l, $email, $jalur, $r) {
            // Selalu data baru: pengunjung tidak boleh mengubah data pelamar lama hanya dengan mengetik emailnya.
            $p = Pelamar::create(['nama' => $d['nama'], 'email' => $email, 'telepon' => $d['telepon'], 'kota' => $d['kota'] ?? null, 'pendidikan' => $d['pendidikan'], 'pengalaman_tahun' => $d['pengalaman_tahun'], 'keahlian' => $d['keahlian'] ?? null, 'ringkasan' => $d['ringkasan'] ?? null, 'tautan' => $d['tautan'] ?? null, 'sumber' => empty($d['kode_rujukan']) ? 'situs' : 'rujukan', 'cv' => $jalur,
                'teks_cv' => $r->file('cv')->getClientOriginalExtension() === 'pdf' ? PenilaiCv::bacaPdf(storage_path('app/private/'.$jalur)) : null, 'bank_talenta' => $r->boolean('bank_talenta'), 'persetujuan_data' => now(), 'hapus_setelah' => today()->addMonths((int) Pengaturan::ambil('hapus_pelamar_bulan'))]);

            return Lamaran::create(['lowongan_id' => $l->id, 'pelamar_id' => $p->id, 'tahap' => 'masuk', 'masuk_tahap_pada' => now(), 'gaji_harapan' => $d['gaji_harapan'] ?? null, 'token' => Str::random(40), 'perujuk_id' => empty($d['kode_rujukan']) ? null : Karyawan::where('nik_karyawan', $d['kode_rujukan'])->where('status', 'aktif')->value('id')]);
        });
        PenilaiCv::nilai($x);
        Pemberitahuan::kePengelola('rekrutmen', "Lamaran baru: {$l->judul}", $d['nama'], "/rekrutmen/{$x->id}", $l->perusahaan_id);
        Otomasi::picu('lamaran.masuk', ['id' => $x->id, 'lowongan_id' => $l->id, 'karyawan_id' => null]);

        return redirect("/lamaran/{$x->token}")->with('ok', 'Lamaran Anda sudah kami terima. Simpan alamat halaman ini untuk melihat perkembangannya.');
    }

    public function status(string $token)
    {
        return view('publik.lamaran', ['l' => Lamaran::with('lowongan.perusahaan', 'pelamar')->where('token', $token)->firstOrFail(), 'tahap' => self::TAHAP]);
    }

    public function hapusData(string $token)
    {
        $l = Lamaran::with('pelamar')->where('token', $token)->whereNull('karyawan_id')->firstOrFail();
        $p = $l->pelamar;
        $p->cv && Storage::disk('local')->delete($p->cv);
        $p->delete();

        return redirect('/karier')->with('ok', 'Data lamaran Anda sudah dihapus.');
    }

    public function penawaran(Request $r, string $token)
    {
        $p = Penawaran::with('lamaran.pelamar', 'lamaran.lowongan.perusahaan')->where('token', $token)->where('status', '!=', 'dibatalkan')->firstOrFail();
        $lewat = $p->status === 'terkirim' && $p->berlaku_sampai->lt(today());
        if ($r->isMethod('get')) {
            return view('publik.penawaran', ['p' => $p, 'lewat' => $lewat]);
        }
        abort_if($lewat || $p->status !== 'terkirim', 422, 'Penawaran ini sudah tidak bisa dijawab.');
        $d = $r->validate(['jawab' => 'required|in:terima,tolak', 'nama_ttd' => 'required_if:jawab,terima|nullable|string|max:190'], ['nama_ttd.required_if' => 'Tulis nama lengkap Anda sebagai tanda setuju.']);
        $p->update(['status' => $d['jawab'] === 'terima' ? 'diterima' : 'ditolak', 'dijawab_pada' => now(), 'nama_ttd' => $d['nama_ttd'] ?? null]);
        Pemberitahuan::kePengelola('rekrutmen', $p->lamaran->pelamar->nama.($d['jawab'] === 'terima' ? ' menerima' : ' menolak').' penawaran', $p->lamaran->lowongan->judul, "/rekrutmen/{$p->lamaran_id}", $p->lamaran->lowongan->perusahaan_id);

        return back()->with('ok', 'Jawaban Anda sudah kami terima.');
    }

    public function tes(Request $r, string $token)
    {
        $h = HasilTes::with('tes', 'lamaran.pelamar')->where('token', $token)->firstOrFail();
        $batas = $h->mulai?->copy()->addMinutes($h->tes->durasi_menit);
        if ($r->isMethod('get')) {
            return view('publik.tes', ['h' => $h, 'batas' => $batas]);
        }
        if (! $h->mulai) {
            $h->update(['mulai' => now()]);

            return redirect("/tes/{$token}");
        }
        abort_if($h->selesai, 422, 'Tes ini sudah selesai.');
        // Toleransi satu menit untuk pengiriman yang lambat.
        $tepat = now()->lte($batas->copy()->addMinute());
        $jawab = array_map('intval', array_filter((array) $r->input('j', []), 'is_scalar'));
        $nilai = $tepat ? KomunitasController::nilaiSoal($h->tes->soal, $jawab) : 0;
        $h->update(['jawaban' => $jawab, 'selesai' => now(), 'nilai' => $nilai, 'lulus' => $nilai >= $h->tes->nilai_lulus]);

        return redirect("/tes/{$token}");
    }
}
