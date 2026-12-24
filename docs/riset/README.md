# Riset pesaing

Dibaca pada 24 Desember 2026: halaman resmi 37 produk, terdiri dari 22 yang dijual untuk pasar Indonesia dan 15 internasional, ditambah ulasan penggunanya. Fitur dicocokkan dengan daftar 115 fitur di 12 kelompok.

"Tidak disebut" berarti fitur itu tidak ditemukan di halaman resmi yang dibaca. Itu bukan bukti bahwa produknya tidak punya.

- [matriks-fitur.csv](matriks-fitur.csv): tiap fitur untuk tiap produk, dan aplikasi ini
- [sumber.csv](sumber.csv): alamat halaman yang menjadi dasar tiap isian

## Hasil untuk aplikasi ini

Dari 115 fitur, 99 ada, 15 baru sebagian, dan 1 belum ada.

### Belum ada atau baru sebagian

| Fitur | Keadaan |
|---|---|
| Integrasi mesin fingerprint / biometrik | Menerima kiriman mesin yang memakai protokol ADMS (umum pada mesin ZKTeco dan turunannya) serta impor berkas log. Belum dicoba dengan mesin sungguhan. |
| Ekspor pajak e-Bupot / Coretax XML | Berkas Excel sesuai kolom konverter DJP, dan XML yang belum diuji unggah ke Coretax. |
| Ekspor SIPP / e-Dabu BPJS | Data iuran dan peserta dalam Excel. Susunan kolom resmi SIPP dan e-Dabu belum bisa dipastikan. |
| File transfer bank massal / payroll disbursement | Berkas daftar transfer Excel dan CSV umum. Format khusus tiap bank dan transfer langsung belum ada. |
| Jurnal akuntansi / integrasi akuntansi | Jurnal berimbang dalam Excel dan API. Belum tersambung langsung ke merek aplikasi akuntansi. |
| Multi mata uang | Nilai setara mata uang asing tampil di slip memakai kurs yang diisi. Perhitungan tetap dalam rupiah. |
| Earned wage access (gaji di muka) | Pengajuan, batas, dan potong gaji. Uangnya tetap ditransfer perusahaan, tidak ada penyalur dana. |
| Tes / asesmen kandidat | Tes pilihan ganda buatan sendiri dengan batas waktu. Tidak ada tes psikologi berlisensi. |
| AI penyaring CV | Skor kecocokan CV dihitung dari aturan yang terlihat, bukan AI, supaya alasannya bisa diperiksa. |
| Analitik turnover / biaya tenaga kerja / prediksi | Tingkat keluar, biaya tenaga kerja, dan tanda risiko keluar dari aturan sederhana, bukan model prediksi. |
| Aplikasi Android / iOS | Aplikasi Android asli dan aplikasi web yang bisa dipasang di iPhone. Belum ada aplikasi iOS di App Store. |
| 2FA / SSO | Verifikasi dua langkah dan masuk dengan Google. SSO SAML atau Microsoft belum ada. |
| Notifikasi email / WhatsApp / push | Email dan WhatsApp setelah kuncinya diisi. Kabar di aplikasi Android diperiksa tiap 15 menit, bukan push seketika. |
| Multi bahasa | Belum. Baru bahasa Indonesia. |
| Enkripsi / ISO 27001 / kepatuhan data pribadi | Data sensitif disandikan, ada catatan perubahan dan masa simpan data. Tidak ada sertifikat ISO 27001. |
| Integrasi Slack / Google / Microsoft / marketplace | Kalender langganan (Google, Outlook, iPhone), Google untuk masuk, webhook, dan API. Belum ada Slack, Teams, atau toko aplikasi. |

Hal lain yang dimiliki pesaing dan tidak ada di aplikasi ini:

- layanan orang: konsultan payroll, setoran pajak dan BPJS atas nama perusahaan, serta tim bantuan 24 jam
- penyaluran gaji langsung dari aplikasi ke rekening, pinjaman dari lembaga keuangan, dan kartu perusahaan
- pemasangan lowongan otomatis ke situs pencari kerja; aplikasi ini hanya menyediakan umpan XML
- payroll resmi di luar Indonesia

### Ada di aplikasi ini dan jarang disebut produk Indonesia

| Fitur | Disebut oleh produk Indonesia |
|---|---|
| Delegasi / pengganti persetujuan | 0 dari 22 |
| Pelaporan pelanggaran anonim (whistleblowing) | 0 dari 22 |
| Rapel dan penyesuaian gaji (retroaktif) | 1 dari 22 |
| Kalibrasi nilai | 1 dari 22 |
| Mood tracker / wellness | 1 dari 22 |
| Pemesanan ruang rapat / fasilitas | 1 dari 22 |
| K3 / insiden kerja | 1 dari 22 |
| Formulir kustom / permintaan umum | 1 dari 22 |
| Upah minimum: pemeriksaan UMP/UMK | 2 dari 22 |
| Offering letter | 2 dari 22 |
| OCR struk | 3 dari 22 |
| Helpdesk HR / kasus / tiket | 3 dari 22 |
| Knowledge base / kebijakan perusahaan | 3 dari 22 |

## Jumlah fitur yang disebut tiap produk

| Produk | Pasar | Fitur disebut |
|---|---|---|
| SunFish HR | Indonesia | 96 |
| Mekari Talenta | Indonesia | 87 |
| Zoho People + Payroll | Internasional | 86 |
| Darwinbox | Internasional | 81 |
| LinovHR | Indonesia | 78 |
| KantorKu HRIS | Indonesia | 75 |
| GajiHub | Indonesia | 69 |
| Gadjian + Hadirr | Indonesia | 66 |
| HashMicro HRM | Indonesia | 65 |
| Frappe HR | Internasional | 63 |
| Workday HCM | Internasional | 59 |
| BIPO HRMS | Indonesia | 57 |
| Rippling | Internasional | 57 |
| Deel | Internasional | 57 |
| Oracle HCM | Internasional | 57 |
| PayrollBozz | Indonesia | 56 |
| Personio | Internasional | 56 |
| OrangeHRM | Internasional | 55 |
| CATAPA | Indonesia | 53 |
| Factorial | Internasional | 53 |
| GreatDay HR | Indonesia | 51 |
| BambooHR | Internasional | 51 |
| Odoo HR | Internasional | 51 |
| Kerjoo | Indonesia | 50 |
| ScaleOcean HRIS | Indonesia | 49 |
| HiBob | Internasional | 49 |
| SAP SuccessFactors | Internasional | 49 |
| Humanis | Indonesia | 44 |
| Andal (Kharisma HCM / PayMaster) | Indonesia | 40 |
| Swingvy (bukan khusus Indonesia) | Indonesia | 40 |
| HRD Pintar | Indonesia | 37 |
| Gusto | Internasional | 37 |
| StaffAny Indonesia | Indonesia | 35 |
| Jojonomic (Jojo Suite) | Indonesia | 27 |
| Krishand Payroll | Indonesia | 25 |
| Fingerspot.io | Indonesia | 23 |
| Sigma HRIS | Indonesia | 17 |

## Keluhan pengguna yang dijadikan patokan

- Lokasi GPS meleset sehingga absen ditolak. Di aplikasi ini HR bisa memilih menandai saja, dan batas akurasinya bisa diatur.
- Aplikasi berputar atau keluar sendiri tepat saat jam masuk. Absen di aplikasi ini disimpan dulu di HP bila internet putus, lalu dikirim sendiri.
- Absen shift malam hilang atau pindah tanggal. Absen pulang selalu dipasangkan dengan absen masuknya, dan ada ujinya.
- Slip tidak bisa dijelaskan. Tiap baris slip menyimpan cara hitungnya dan aturan yang dipakai.
