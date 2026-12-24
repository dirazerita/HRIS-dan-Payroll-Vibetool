# Sumber aturan yang dipakai mesin hitung (dibaca 24 Desember 2026)

| Aturan | Isi yang dipakai | Sumber | Cara baca |
|---|---|---|---|
| PP 58/2023 | Tabel TER bulanan A (44 baris), B (40), C (41); TER harian 0% s.d. Rp450.000 dan 0,5% s.d. Rp2.500.000 | https://www.pajak.go.id/sites/default/files/lampiran/Lampiran%20PP58TAHUN2023.pdf | Lampiran resmi |
| PMK 168/2023 | Biaya jabatan 5% maks Rp500.000/bulan, masa pajak terakhir, harian, bukan pegawai 50%, contoh Tuan A s.d. P | https://jdih.kemenkeu.go.id/api/download/e60a82e0-b218-40f5-9d18-b924aa1e11ce/2023pmkeuangan168.pdf | Naskah resmi (status: berlaku) |
| PMK 105/2025 | PPh 21 DTP 2026: 5 sektor, bruto tetap dan teratur maks Rp10 juta, diuji Januari/bulan pertama, dibayar tunai, kelebihan akhir tahun tidak dikembalikan | https://ortax.org/pph-21-dtp-sektor-tertentu-berlaku-sepanjang-tahun-2026-ini-rincian-syaratnya | Ringkasan |
| PP 68/2009 | PPh final pesangon 0/5/15/25% | https://jdih.kemenkeu.go.id/fulltext/2009/68TAHUN2009PP.htm | Naskah resmi |
| UU 27/2026 (berlaku 28 Okt 2026) | Pasal 82 PKWT 2 th + 2x1 th; 115 jam kerja; 116 dan 125 lembur; 118 cuti; 120-124 haid, melahirkan, pendampingan; 144 UMK mikro/kecil; 149 upah saat sakit dan izin berbayar; 150 upah pokok min 75% | https://jdih.kemnaker.go.id/asset/data_puu/2026uu027.pdf | Naskah resmi, terbaca s.d. Pasal 166 |
| UU 27/2026 Pasal 232-249 | Tabel pesangon, UPMK, UPH, uang pisah, pengali per alasan PHK | https://literasihukum.com/hitung-pesangon-phk-uu-27-2026-2 , https://www.callmylawyer.id/artikel/pesangon-uu-27-2026 , https://kkasbs.com/uu-27-tahun-2026-aturan-baru-pesangon-upmk-dan-uang-pisah/ | 3 ringkasan yang saling cocok, BUKAN naskah resmi |
| PP 35/2021 | Kompensasi PKWT, dasar upah lembur 75%, pesangon untuk PHK sebelum 28 Okt 2026 | https://jdih.djsn.go.id/assets/file/pp 35 tahun 2021.pdf | Naskah resmi |
| Permenaker 6/2016 | THR, prorata, H-7, denda 5% | https://peraturan.go.id/files/bn375-2016.pdf | Naskah resmi |
| BPJS Ketenagakerjaan | JHT 3,7/2; JP 2/1 plafon Rp11.086.300 mulai Mar 2026; JKK 0,24-1,74; JKM 0,3; JKP tanpa iuran tambahan | https://x.com/BPJSTKinfo/status/2028647882178388161 , https://www.talenthunts.id/id/article/iuran-bpjs-ketenagakerjaan | Akun resmi + ringkasan |
| BPJS Kesehatan | 4% + 1%, plafon Rp12.000.000, dasar minimal UMK | https://www.payrollbozz.com/artikel/cara-menghitung-iuran-bpjs-karyawan/ | Ringkasan |
| UMP 2027 | 38 provinsi | https://finance.detik.com/berita-ekonomi-bisnis/d-8789586/lengkap-ini-daftar-ump-2027-di-seluruh-provinsi | Berita, mengutip Kemnaker |
| Libur 2026 dan 2027 | SKB 3 Menteri | https://finance.detik.com/berita-ekonomi-bisnis/d-8121319/ , https://www.halamanindonesia.com/2026/12/15/skb-3-menteri-2027-resmi-terbit-ini-daftar-18-hari-libur-nasional-dan-8-cuti-bersama/ | Berita |

Belum final per tanggal baca: kenaikan PTKP 2027 dan perluasan PPh 21 DTP ke semua sektor (baru rencana, belum ada PMK), serta PP pelaksana UU 27/2026 (tenggat Oktober 2027).

## Cara memperbarui aturan

Buka **Aturan & tarif** di menu Gaji, pilih aturannya, ubah angkanya, isi tanggal mulai berlaku dan sumbernya, lalu simpan. Versi lama tetap ada, jadi gaji bulan lama selalu dihitung dengan aturan lama. Tidak perlu mengubah kode.

## Yang sudah dicocokkan dengan contoh resmi

`tests/Unit/HitunganResmiTest.php` menjalankan contoh perhitungan di lampiran PMK 168/2023 (Tuan A sampai H dan P), tabel TER, plafon BPJS, lembur, THR, kompensasi PKWT, dan pesangon. `tests/Feature/GajiTest.php` menghitung ulang PPh 21 setahun tiap karyawan contoh langsung dari tarif Pasal 17, lalu membandingkannya dengan jumlah potongan dari mesin gaji.

## Yang perlu dicocokkan sendiri

- Pengali pesangon menurut UU 27/2026 dibaca dari tiga ringkasan yang saling cocok, karena naskah resmi yang bisa dibuka berhenti di Pasal 166. Cocokkan dengan naskah resmi sebelum membayar pesangon.
- Upah minimum kabupaten dan kota tidak diisi. Isi UMK di data Lokasi kerja.
- Kelas risiko JKK diisi per perusahaan, sesuai penetapan BPJS Ketenagakerjaan.
- Berkas untuk Coretax, SIPP, e-Dabu, dan bank belum pernah dicoba diunggah.
