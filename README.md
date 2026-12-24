# HRIS & Payroll Vibetool

Aplikasi HR dan penggajian untuk perusahaan di Indonesia: data karyawan, absen, cuti, gaji, pajak, BPJS, rekrutmen, kinerja, pelatihan, dan layanan karyawan dalam satu tempat.

**Dibuat Oleh : Harindra Darmawan. Powered By Vibetool.Id**

- **Web** untuk HR, keuangan, dan atasan. Halaman karyawan juga nyaman dibuka di HP dan bisa dipasang seperti aplikasi.
- **Aplikasi Android** untuk karyawan: absen dengan foto dan lokasi, pengajuan, persetujuan, dan slip gaji. Kodenya di folder [`android`](android).

## Isi aplikasi

| Bagian | Yang bisa dilakukan |
|---|---|
| Karyawan | Banyak perusahaan, bagan organisasi, kontrak dan pengingatnya, dokumen, mutasi, surat dengan tanda tangan di layar dan kode periksa, aset, daftar tugas masuk dan keluar, perhitungan pesangon |
| Kehadiran | Absen GPS, foto, cocokkan wajah, QR di tablet, kartu, mesin ADMS, absen tanpa internet, penanda lokasi palsu, shift malam, susun jadwal, tukar shift, shift terbuka, lembur, lembar waktu, kunjungan lapangan, jejak lokasi |
| Cuti | Jatah otomatis, sisa tahun lalu, hangus, cuti pengganti lembur, tanggal tutup, persetujuan bertingkat, pengganti penyetuju, naik sendiri bila didiamkan |
| Gaji | PPh 21 TER dan masa terakhir, gross, gross up, ditanggung perusahaan, PPh ditanggung pemerintah, BPJS, THR, bonus, rapel, harian, borongan, prorata, komponen berumus, dua orang penyetuju, simulasi, jurnal, slip PDF bersandi, bukti potong A1, struktur dan skala upah, kenaikan gaji massal |
| Keuangan karyawan | Pinjaman dengan cicilan otomatis, klaim dengan plafon dan penanda struk ganda, perjalanan dinas, gaji di muka, kas kecil |
| Rekrutmen | Permintaan karyawan, halaman karier, papan pelamar, skor CV, tes dengan batas waktu, wawancara, penawaran yang dijawab daring, pelamar menjadi karyawan |
| Kinerja dan pelatihan | KPI, OKR, penilaian 360, kalibrasi, kotak talenta, suksesi, kompetensi, obrolan empat mata, rencana pengembangan, kursus dengan kuis dan sertifikat |
| Keterlibatan | Pengumuman, survei anonim, linimasa, pujian dan poin, suasana hati, tiket HR, laporan pelanggaran anonim, kebijakan yang harus disetujui |
| Operasional | Tugas, ruang rapat, kendaraan, tamu, K3, pembuat formulir |
| Pengelolaan | 19 laporan siap pakai, pembuat laporan, peran dan hak akses, catatan perubahan, otomasi, webhook, API |

Perbandingan dengan 37 produk lain, termasuk **yang belum dimiliki aplikasi ini**, ada di [docs/riset](docs/riset/README.md). Dasar hitungan pajak, BPJS, THR, lembur, dan pesangon ada di [docs/regulasi.md](docs/regulasi.md).

## Mencoba di komputer

Perlu PHP 8.3 atau lebih baru (dengan gd, intl, zip, pdo_sqlite) dan Composer. Tampilan sudah dirakit, jadi Node.js tidak wajib.

```bash
git clone https://github.com/dirazerita/HRIS-dan-Payroll-Vibetool.git
cd HRIS-dan-Payroll-Vibetool
composer install
cp .env.example .env
```

Ubah `APP_DEMO=false` menjadi `APP_DEMO=true` di `.env`, lalu:

```bash
touch database/database.sqlite
php artisan key:generate
php artisan migrate --seed
php artisan serve
```

Buka http://localhost:8000. Semua orang dan perusahaan di data contoh karangan. Kata sandi semua akun contoh: `demo12345`.

| Email | Peran |
|---|---|
| pemilik@contoh.test | Semua akses |
| hr@contoh.test | HR, menghitung gaji |
| keuangan@contoh.test | Menyetujui gaji |
| atasan@contoh.test | Kepala tim, tidak melihat gaji |
| karyawan@contoh.test | Karyawan |

Pada mode contoh, gaji tidak bisa ditandai sudah dibayar.

## Memasang dari halaman Releases

Unduh `hris-payroll-vibetool-<versi>.zip` dari [Releases](https://github.com/dirazerita/HRIS-dan-Payroll-Vibetool/releases) lalu ekstrak. Pustaka PHP dan tampilannya sudah ada di dalam, jadi lewati `git clone` dan `composer install`, dan mulai dari `cp .env.example .env`. Untuk mencoba, lanjutkan langkah di bagian sebelumnya. Untuk dipakai sungguhan, ikuti bagian berikutnya.

Memperbarui dari zip: cadangkan basis data, berkas `.env`, dan folder `storage/app`, ekstrak isi zip baru menimpa folder lama, lalu jalankan `php artisan hris:pasang` dan `php artisan optimize`.

## Memasang untuk dipakai sungguhan

Contoh untuk hosting bersama seperti Hostinger dengan akses SSH:

1. Buat basis data MySQL di panel hosting.
2. Taruh kode di luar `public_html`, lalu arahkan domain atau subdomain ke folder `public` milik aplikasi ini.
3. Jalankan `composer install --no-dev --optimize-autoloader` dan `cp .env.example .env`.
4. Isi `.env`: `APP_URL` dengan alamat https, `DB_CONNECTION=mysql` beserta `DB_*`, dan `SESSION_SECURE_COOKIE=true`. Biarkan `APP_DEMO=false`.
5. Jalankan:

   ```bash
   php artisan key:generate
   php artisan hris:pasang
   php artisan optimize
   ```

   Perintah `hris:pasang` membuat tabel, mengisi aturan pajak dan hari libur, lalu menanyakan nama perusahaan dan email pemilik. Kata sandi sementaranya tampil sekali.
6. Tambahkan satu cron yang berjalan setiap menit:

   ```bash
   cd /alamat/aplikasi && php artisan schedule:run >/dev/null 2>&1
   ```

**Simpan `APP_KEY` di tempat aman.** Gaji, rekening, dan nomor identitas disandikan dengan kunci itu. Tanpa kunci yang sama, datanya tidak bisa dibuka lagi, termasuk dari cadangan.

Setelah masuk, urutannya: lengkapi data perusahaan dan lokasi kerja (termasuk UMK dan kelas risiko JKK), periksa pola kerja dan komponen gaji, impor karyawan dari Excel, lalu isi saldo pajak awal bila mulai di tengah tahun.

Untuk memperbarui versi: ambil kode baru, jalankan `composer install --no-dev`, lalu `php artisan hris:pasang` dan `php artisan optimize`.

### Mati sampai Anda menyalakannya

Email, WhatsApp, jawaban AI, pembaca struk, dan masuk dengan Google memerlukan akun Anda sendiri. Isi kuncinya di **Pengaturan**. Biaya layanannya ditagih penyedia ke akun Anda.

## Aplikasi Android

APK percobaan ada di halaman [Releases](https://github.com/dirazerita/HRIS-dan-Payroll-Vibetool/releases). APK ini memakai tanda tangan percobaan, jadi versi berikutnya mungkin harus dipasang ulang dari awal. Saat pertama dibuka, isi alamat aplikasi web Anda (harus https).

Merakit sendiri dengan Android Studio: buka folder `android`. Supaya karyawan tidak perlu mengetik alamat, rakit dengan `./gradlew assembleRelease -Pserver=https://hr.perusahaan.co.id`. Untuk Play Store, tanda tangani dengan kunci milik Anda sendiri.

## Uji

```bash
php artisan test            # hitungan resmi, alur gaji, absen, cuti, hak akses, semua modul dan tautan
npm ci && npx playwright test   # peramban sungguhan, perlu aplikasi berjalan dengan data contoh
```

GitHub menjalankan semuanya pada SQLite, MySQL, dan MariaDB setiap ada perubahan.

## Batas yang perlu diketahui

- Aplikasi ini menyiapkan berkas pajak, BPJS, dan transfer bank, tetapi tidak mengirim, melapor, atau membayar apa pun. Berkas untuk Coretax, SIPP, e-Dabu, dan bank belum pernah dicoba diunggah.
- Pengali pesangon UU 27/2026 dibaca dari ringkasan, bukan naskah resmi. Cocokkan dulu sebelum membayar.
- PTKP 2027 dan perluasan PPh ditanggung pemerintah belum terbit saat aplikasi dibuat. Perbarui lewat **Aturan & tarif** bila sudah terbit.
- Mesin absen ADMS diuji dengan data tiruan, belum dengan mesinnya.
- Jawaban AI, pembaca struk, WhatsApp, email, dan masuk dengan Google diuji dengan server tiruan, belum dengan akun sungguhan. Setelah mengisi kuncinya, pakai tombol percobaan di Pengaturan.
- Cocokkan wajah berjalan di HP. Orang yang sengaja memakai video atau topeng masih mungkin lolos.
- Jalankan gaji paralel dengan cara lama paling sedikit satu bulan sebelum beralih penuh.

## Untuk pengembang

Laravel 13, Blade, Tailwind 4, dan Alpine. Halaman data dibangun dari definisi di `app/Modul/definisi`. Mesin gaji ada di `app/Penggajian`, dan nilai aturannya di tabel `regulasi`, bukan di kode. Kontrak API aplikasi HP ada di `routes/api.php` awalan `/api/hp`, dan API integrasi di `/api/v1` dengan kunci dari menu **Kunci API**.
