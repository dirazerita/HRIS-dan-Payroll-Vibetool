<?php

/**
 * Angka aturan bawaan, berversi tanggal berlaku. Semua baris ini masuk ke tabel
 * "regulasi" dan bisa diubah lewat menu Aturan & tarif tanpa mengubah kode.
 * Asal tiap angka: docs/regulasi.md
 */
$j = 1_000;

return [
    ['kode' => 'ptkp', 'nama' => 'Penghasilan Tidak Kena Pajak', 'berlaku' => '2016-01-01',
        'sumber' => 'PMK 101/2016, dipakai pada contoh PMK 168/2023', 'nilai' => ['diri' => 54_000_000, 'kawin' => 4_500_000, 'tanggungan' => 4_500_000, 'maks_tanggungan' => 3]],

    ['kode' => 'pasal17', 'nama' => 'Tarif progresif Pasal 17', 'berlaku' => '2022-01-01', 'sumber' => 'UU 7/2021 (HPP) Pasal 17 ayat (1) huruf a',
        'nilai' => ['lapisan' => [[60_000_000, 5], [250_000_000, 15], [500_000_000, 25], [5_000_000_000, 30], [null, 35]]]],

    ['kode' => 'pph21', 'nama' => 'Ketentuan umum PPh 21', 'berlaku' => '2024-01-01', 'sumber' => 'PMK 168/2023 Pasal 10, 12, 16',
        'nilai' => ['biaya_jabatan_persen' => 5, 'biaya_jabatan_maks_bulan' => 500_000, 'bukan_pegawai_dpp_persen' => 50, 'harian_batas' => 2_500_000, 'pph26_persen' => 20]],

    ['kode' => 'ter_harian', 'nama' => 'Tarif efektif harian', 'berlaku' => '2024-01-01', 'sumber' => 'PP 58/2023 lampiran',
        'nilai' => ['lapisan' => [[450_000, 0], [2_500_000, 0.5]]]],

    ['kode' => 'ter', 'nama' => 'Tarif efektif rata-rata bulanan (TER)', 'berlaku' => '2024-01-01', 'sumber' => 'PP 58/2023 lampiran', 'nilai' => [
        'kategori' => ['TK/0' => 'A', 'TK/1' => 'A', 'K/0' => 'A', 'TK/2' => 'B', 'TK/3' => 'B', 'K/1' => 'B', 'K/2' => 'B', 'K/3' => 'C'],
        'A' => array_map(fn ($b) => [$b[0] ? $b[0] * $j : null, $b[1]], [
            [5400, 0], [5650, .25], [5950, .5], [6300, .75], [6750, 1], [7500, 1.25], [8550, 1.5], [9650, 1.75], [10050, 2], [10350, 2.25], [10700, 2.5],
            [11050, 3], [11600, 3.5], [12500, 4], [13750, 5], [15100, 6], [16950, 7], [19750, 8], [24150, 9], [26450, 10], [28000, 11], [30050, 12],
            [32400, 13], [35400, 14], [39100, 15], [43850, 16], [47800, 17], [51400, 18], [56300, 19], [62200, 20], [68600, 21], [77500, 22], [89000, 23],
            [103000, 24], [125000, 25], [157000, 26], [206000, 27], [337000, 28], [454000, 29], [550000, 30], [695000, 31], [910000, 32], [1400000, 33], [null, 34]]),
        'B' => array_map(fn ($b) => [$b[0] ? $b[0] * $j : null, $b[1]], [
            [6200, 0], [6500, .25], [6850, .5], [7300, .75], [9200, 1], [10750, 1.5], [11250, 2], [11600, 2.5], [12600, 3], [13600, 4], [14950, 5],
            [16400, 6], [18450, 7], [21850, 8], [26000, 9], [27700, 10], [29350, 11], [31450, 12], [33950, 13], [37100, 14], [41100, 15], [45800, 16],
            [49500, 17], [53800, 18], [58500, 19], [64000, 20], [71000, 21], [80000, 22], [93000, 23], [109000, 24], [129000, 25], [163000, 26],
            [211000, 27], [374000, 28], [459000, 29], [555000, 30], [704000, 31], [957000, 32], [1405000, 33], [null, 34]]),
        'C' => array_map(fn ($b) => [$b[0] ? $b[0] * $j : null, $b[1]], [
            [6600, 0], [6950, .25], [7350, .5], [7800, .75], [8850, 1], [9800, 1.25], [10950, 1.5], [11200, 1.75], [12050, 2], [12950, 3], [14150, 4],
            [15550, 5], [17050, 6], [19500, 7], [22700, 8], [26600, 9], [28100, 10], [30100, 11], [32600, 12], [35400, 13], [38900, 14], [43000, 15],
            [47400, 16], [51200, 17], [55800, 18], [60400, 19], [66700, 20], [74500, 21], [83200, 22], [95600, 23], [110000, 24], [134000, 25],
            [169000, 26], [221000, 27], [390000, 28], [463000, 29], [561000, 30], [709000, 31], [965000, 32], [1419000, 33], [null, 34]]),
    ]],

    ['kode' => 'dtp', 'nama' => 'PPh 21 ditanggung pemerintah', 'berlaku' => '2026-01-01', 'sampai' => '2026-12-31', 'sumber' => 'PMK 105/2025 (tahun pajak 2026)',
        'nilai' => ['aktif' => true, 'batas_bulanan' => 10_000_000, 'batas_harian' => 500_000, 'sektor' => ['alas_kaki', 'tekstil', 'furnitur', 'kulit', 'pariwisata']]],

    ['kode' => 'bpjs_kesehatan', 'nama' => 'Iuran BPJS Kesehatan', 'berlaku' => '2020-07-01', 'sumber' => 'Perpres 64/2020',
        'nilai' => ['perusahaan' => 4, 'karyawan' => 1, 'plafon' => 12_000_000, 'tambahan_keluarga' => 1]],

    ['kode' => 'bpjs_tk', 'nama' => 'Iuran BPJS Ketenagakerjaan', 'berlaku' => '2025-03-01', 'sumber' => 'PP 44/2015, PP 45/2015, PP 46/2015, PP 6/2025',
        'nilai' => ['jht_perusahaan' => 3.7, 'jht_karyawan' => 2, 'jp_perusahaan' => 2, 'jp_karyawan' => 1, 'jp_plafon' => 10_547_400, 'jp_usia_maks' => 59, 'jkm' => 0.3,
            'jkk' => ['sangat_rendah' => 0.24, 'rendah' => 0.54, 'sedang' => 0.89, 'tinggi' => 1.27, 'sangat_tinggi' => 1.74]]],
    ['kode' => 'bpjs_tk', 'nama' => 'Iuran BPJS Ketenagakerjaan', 'berlaku' => '2026-03-01', 'sumber' => 'Plafon JP Maret 2026 dari akun resmi BPJS Ketenagakerjaan',
        'nilai' => ['jht_perusahaan' => 3.7, 'jht_karyawan' => 2, 'jp_perusahaan' => 2, 'jp_karyawan' => 1, 'jp_plafon' => 11_086_300, 'jp_usia_maks' => 59, 'jkm' => 0.3,
            'jkk' => ['sangat_rendah' => 0.24, 'rendah' => 0.54, 'sedang' => 0.89, 'tinggi' => 1.27, 'sangat_tinggi' => 1.74]]],

    ['kode' => 'lembur', 'nama' => 'Upah kerja lembur', 'berlaku' => '2021-02-02', 'sumber' => 'PP 35/2021 Pasal 26, 31, 32; sama dengan UU 27/2026 Pasal 116 dan 125',
        'nilai' => ['pembagi' => 173, 'maks_jam_hari' => 4, 'maks_jam_minggu' => 18, 'dasar_min_persen' => 75,
            'hari_kerja' => [[1, 1.5], [null, 2]], 'libur_5_hari' => [[8, 2], [9, 3], [null, 4]], 'libur_6_hari' => [[7, 2], [8, 3], [null, 4]], 'libur_hari_pendek' => [[5, 2], [6, 3], [null, 4]]]],

    ['kode' => 'thr', 'nama' => 'Tunjangan Hari Raya', 'berlaku' => '2016-03-08', 'sumber' => 'Permenaker 6/2016 Pasal 2 s.d. 10',
        'nilai' => ['min_bulan' => 1, 'bulan_penuh' => 12, 'hari_sebelum' => 7, 'denda_persen' => 5]],

    ['kode' => 'cuti', 'nama' => 'Cuti dan izin berbayar', 'berlaku' => '2003-03-25', 'sumber' => 'UU 13/2003 dan UU 6/2023',
        'nilai' => ['tahunan' => 12, 'cuti_bersama_memotong' => true, 'istirahat_panjang_hari' => 0, 'istirahat_panjang_tahun' => 0, 'pendampingan_istri' => 2, 'upah_sakit' => [100, 75, 50, 25]]],
    ['kode' => 'cuti', 'nama' => 'Cuti dan izin berbayar', 'berlaku' => '2026-10-28', 'sumber' => 'UU 27/2026 Pasal 118 s.d. 124 dan 149',
        'nilai' => ['tahunan' => 12, 'cuti_bersama_memotong' => false, 'istirahat_panjang_hari' => 30, 'istirahat_panjang_tahun' => 5, 'pendampingan_istri' => 2, 'upah_sakit' => [100, 75, 50, 25]]],

    ['kode' => 'pkwt', 'nama' => 'Perjanjian kerja waktu tertentu', 'berlaku' => '2021-02-02', 'sumber' => 'PP 35/2021 Pasal 8, 15, 16',
        'nilai' => ['maks_tahun_awal' => 5, 'maks_tahun_total' => 5, 'maks_perpanjangan' => null, 'pemberitahuan_hari' => 0]],
    ['kode' => 'pkwt', 'nama' => 'Perjanjian kerja waktu tertentu', 'berlaku' => '2026-10-28', 'sumber' => 'UU 27/2026 Pasal 82',
        'nilai' => ['maks_tahun_awal' => 2, 'maks_tahun_total' => 4, 'maks_perpanjangan' => 2, 'pemberitahuan_hari' => 7]],

    ['kode' => 'pesangon', 'nama' => 'Pesangon dan pengali PHK', 'berlaku' => '2021-02-02', 'sumber' => 'PP 35/2021 Pasal 40 s.d. 57', 'nilai' => [
        'up' => [1, 2, 3, 4, 5, 6, 7, 8, 9], 'upmk' => [[3, 2], [6, 3], [9, 4], [12, 5], [15, 6], [18, 7], [21, 8], [24, 10]], 'uang_pisah_min' => 0,
        'alasan' => [
            'penggabungan' => ['Penggabungan, peleburan, atau pemisahan perusahaan', 1, 1, false],
            'pengambilalihan' => ['Pengambilalihan perusahaan', 1, 1, false],
            'pengambilalihan_menolak' => ['Pengambilalihan, karyawan tidak bersedia lanjut', 0.5, 1, false],
            'efisiensi_rugi' => ['Efisiensi karena rugi', 0.5, 1, false],
            'efisiensi_cegah_rugi' => ['Efisiensi untuk mencegah rugi', 1, 1, false],
            'tutup_rugi' => ['Perusahaan tutup karena rugi', 0.5, 1, false],
            'tutup_bukan_rugi' => ['Perusahaan tutup bukan karena rugi', 1, 1, false],
            'kahar_tutup' => ['Keadaan memaksa, perusahaan tutup', 0.5, 1, false],
            'kahar_tidak_tutup' => ['Keadaan memaksa, perusahaan tidak tutup', 0.75, 1, false],
            'pkpu_rugi' => ['PKPU karena rugi', 0.5, 1, false],
            'pkpu_bukan_rugi' => ['PKPU bukan karena rugi', 1, 1, false],
            'pailit' => ['Pailit', 0.5, 1, false],
            'kesalahan_perusahaan' => ['Permohonan karyawan karena pelanggaran perusahaan', 1, 1, false],
            'mengundurkan_diri' => ['Mengundurkan diri', 0, 0, true],
            'mangkir' => ['Mangkir 5 hari kerja berturut-turut', 0, 0, true],
            'pelanggaran_sp' => ['Pelanggaran setelah surat peringatan', 0.5, 1, false],
            'pelanggaran_mendesak' => ['Pelanggaran bersifat mendesak', 0, 0, true],
            'sakit_berkepanjangan' => ['Sakit berkepanjangan atau cacat kerja lebih dari 12 bulan', 2, 1, false],
            'pensiun' => ['Memasuki usia pensiun', 1.75, 1, false],
            'meninggal' => ['Meninggal dunia', 2, 1, false],
        ]]],
    ['kode' => 'pesangon', 'nama' => 'Pesangon dan pengali PHK', 'berlaku' => '2026-10-28', 'sumber' => 'UU 27/2026 Pasal 232 s.d. 249 (pengali dibaca dari tiga ringkasan, cocokkan dengan naskah resmi)', 'nilai' => [
        'up' => [1, 2, 3, 4, 5, 6, 7, 8, 9], 'upmk' => [[3, 2], [6, 3], [9, 4], [12, 5], [15, 6], [18, 7], [21, 8], [24, 10]], 'uang_pisah_min' => 1,
        'alasan' => [
            'penggabungan' => ['Penggabungan, peleburan, pengambilalihan, atau pemisahan, karyawan tidak bersedia lanjut', 1, 1, false],
            'penggabungan_ditolak' => ['Penggabungan atau pengambilalihan, perusahaan tidak bersedia menerima karyawan', 2, 1, false],
            'tutup_rugi' => ['Perusahaan tutup karena rugi terus-menerus 2 tahun', 1, 1, false],
            'tutup_pemilik' => ['Perusahaan tutup permanen atas keputusan pemilik', 1, 1.5, false],
            'kahar' => ['Keadaan memaksa', 1, 1, false],
            'pkpu_pailit' => ['PKPU atau pailit', 1, 1, false],
            'kesalahan_perusahaan' => ['Permohonan karyawan karena pelanggaran perusahaan', 2, 1, false],
            'mengundurkan_diri' => ['Mengundurkan diri', 0, 0, true],
            'mangkir' => ['Mangkir 5 hari kerja berturut-turut', 0, 0, true],
            'pelanggaran_sp' => ['Pelanggaran setelah surat peringatan ketiga', 1, 1, false],
            'sakit_berkepanjangan' => ['Sakit berkepanjangan atau disabilitas akibat kerja lebih dari 12 bulan', 2, 2, false],
            'pensiun' => ['Memasuki usia pensiun', 2, 1, false],
            'meninggal' => ['Meninggal dunia', 2, 1, false],
        ]]],

    ['kode' => 'pph_pesangon', 'nama' => 'PPh 21 final pesangon', 'berlaku' => '2009-11-16', 'sumber' => 'PP 68/2009 Pasal 4',
        'nilai' => ['lapisan' => [[50_000_000, 0], [100_000_000, 5], [500_000_000, 15], [null, 25]]]],

    ['kode' => 'upah_minimum', 'nama' => 'Upah minimum provinsi', 'berlaku' => '2027-01-01', 'sumber' => 'Daftar UMP 2027 (detikFinance mengutip Kemnaker, dibaca 24 Des 2026)', 'nilai' => ['pokok_min_persen' => 75, 'mikro_min_persen' => 50, 'provinsi' => [
        'Aceh' => 4197134, 'Sumatera Utara' => 3410000, 'Sumatera Barat' => 3383258, 'Riau' => 4031142, 'Jambi' => 3711516, 'Sumatera Selatan' => 4210059, 'Bengkulu' => 3059085,
        'Lampung' => 3285152, 'Kepulauan Bangka Belitung' => 4299000, 'Kepulauan Riau' => 4229356, 'DKI Jakarta' => 6136941, 'Jawa Barat' => 3000000, 'Jawa Tengah' => 2655454,
        'DI Yogyakarta' => 2725000, 'Jawa Timur' => 2730000, 'Banten' => 3372828, 'Bali' => 4559287, 'Nusa Tenggara Barat' => 2921059, 'Nusa Tenggara Timur' => 2602441,
        'Kalimantan Barat' => 3316862, 'Kalimantan Tengah' => 3949697, 'Kalimantan Selatan' => 4055221, 'Kalimantan Timur' => 4046360, 'Kalimantan Utara' => 4027901,
        'Sulawesi Utara' => 4323465, 'Sulawesi Tengah' => 3452372, 'Sulawesi Selatan' => 4233913, 'Sulawesi Tenggara' => 3568198, 'Gorontalo' => 3748000, 'Sulawesi Barat' => 3502290,
        'Maluku' => 3584844, 'Maluku Utara' => 3650650, 'Papua' => 4661424, 'Papua Barat' => 4118000, 'Papua Barat Daya' => 4042500, 'Papua Tengah' => 4285848, 'Papua Selatan' => 4771600, 'Papua Pegunungan' => 4285850]]],
];
