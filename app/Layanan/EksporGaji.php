<?php

namespace App\Layanan;

use App\Models\Karyawan;
use App\Models\Pengaturan;
use App\Models\PeriodeGaji;
use App\Models\Perusahaan;
use App\Models\SaldoPajakAwal;
use App\Models\SlipGaji;
use App\Penggajian\MesinGaji;
use App\Penggajian\Pph21;
use App\Penggajian\Regulasi;
use DOMDocument;
use Illuminate\Support\Carbon;

/** Berkas untuk bank, BPJS, Coretax, dan pembukuan. */
class EksporGaji
{
    public static function bank(PeriodeGaji $p): array
    {
        $isi = [['No', 'Bank', 'Nomor rekening', 'Nama pemilik', 'Jumlah', 'Berita', 'Email', 'NIK karyawan']];
        foreach ($p->slipGaji()->with('karyawan')->where('ditahan', false)->where('bersih', '>', 0)->get()->sortBy('karyawan.nama')->values() as $i => $s) {
            $k = $s->karyawan;
            $isi[] = [$i + 1, $k->bank, $k->rekening, $k->rekening_nama ?: $k->nama, $s->bersih, mb_substr($p->nama, 0, 30), $k->email, $k->nik_karyawan];
        }

        return $isi;
    }

    /** @return array<string,array> dua lembar: Ketenagakerjaan dan Kesehatan */
    public static function bpjs(PeriodeGaji $p): array
    {
        $tk = [['No', 'Nomor KPJ', 'NIK KTP', 'Nama', 'Tanggal lahir', 'Upah dilaporkan', 'JKK', 'JKM', 'JHT perusahaan', 'JHT karyawan', 'JP perusahaan', 'JP karyawan', 'Total iuran']];
        $kes = [['No', 'Nomor BPJS Kesehatan', 'NIK KTP', 'Nama', 'Iuran perusahaan 4%', 'Iuran karyawan', 'Total iuran']];
        foreach ($p->slipGaji()->with('karyawan.perusahaan', 'karyawan.polaKerja', 'karyawan.komponenKaryawan', 'slipRincian')->get()->sortBy('karyawan.nama')->values() as $i => $s) {
            $r = $s->slipRincian->pluck('nominal', 'kode');
            $n = fn ($k) => (int) ($r[$k] ?? 0);
            $k = $s->karyawan;
            $upah = (new MesinGaji($p))->dasar($k)['bpjs'];
            $t = [$n('P_JKK'), $n('P_JKM'), $n('P_JHT_PERUSAHAAN'), $n('BPJS_JHT'), $n('P_JP_PERUSAHAAN'), $n('BPJS_JP')];
            if (array_sum($t)) {
                $tk[] = [$i + 1, (string) $k->bpjs_tk, (string) $k->nik_ktp, $k->nama, tgl($k->tanggal_lahir, 'DD-MM-YYYY'), $upah, ...$t, array_sum($t)];
            }
            if ($n('P_KES_PERUSAHAAN')) {
                $kes[] = [$i + 1, (string) $k->bpjs_kes, (string) $k->nik_ktp, $k->nama, $n('P_KES_PERUSAHAAN'), $n('BPJS_KES'), $n('P_KES_PERUSAHAAN') + $n('BPJS_KES')];
            }
        }

        return ['Ketenagakerjaan' => $tk, 'Kesehatan' => $kes];
    }

    /** Bukti potong bulanan (BPMP). Karyawan dengan masa pajak terakhir dilaporkan lewat BPA1, bukan di sini. */
    public static function bpmp(Perusahaan $c, int $tahun, int $bulan): array
    {
        $aturan = Regulasi::pada(Carbon::create($tahun, $bulan)->endOfMonth());
        $pph = new Pph21($aturan);
        $slip = SlipGaji::with('karyawan.jabatan')->whereHas('periodeGaji', fn ($q) => $q->where('perusahaan_id', $c->id)->where('tahun', $tahun)->where('bulan', $bulan)->where('simulasi', false)->whereIn('status', ['disetujui', 'dibayar']))->get()->groupBy('karyawan_id');
        $baris = [];
        foreach ($slip as $g) {
            $k = $g[0]->karyawan;
            if ($g->contains('masa_terakhir', true) || ! in_array($k->status_kerja, ['PKWTT', 'PKWT'], true) || $k->kewarganegaraan === 'WNA_NR') {
                continue;
            }
            $bruto = (int) $g->sum('bruto_pajak');
            if ($bruto <= 0) {
                continue;
            }
            $baris[] = ['masa' => $bulan, 'tahun' => $tahun, 'status' => $k->kewarganegaraan === 'WNI' ? 'Resident' : 'Foreign', 'nik' => (string) ($k->nik_ktp ?: $k->npwp), 'paspor' => (string) $k->paspor, 'ptkp' => $k->status_ptkp, 'posisi' => mb_substr((string) ($k->jabatan?->nama ?? 'Karyawan'), 0, 50),
                'fasilitas' => $g->sum('pph_dtp') > 0 ? 'DTP' : 'N/A', 'kode' => '21-100-01', 'bruto' => $bruto, 'tarif' => $pph->tarifTer($k->status_ptkp, $bruto), 'pph' => (int) $g->sum('pph'), 'idtku' => $c->nitku ?: preg_replace('/\D/', '', (string) $c->npwp).'000000', 'tanggal' => Carbon::create($tahun, $bulan)->endOfMonth()->toDateString(), 'nama' => $k->nama];
        }

        return $baris;
    }

    public static function bpmpTabel(Perusahaan $c, array $baris): array
    {
        $isi = [['Masa Pajak', 'Tahun Pajak', 'Status Pegawai', 'NPWP/NIK/TIN', 'Nomor Passport', 'Status', 'Posisi', 'Sertifikat/Fasilitas', 'Kode Objek Pajak', 'Penghasilan Kotor', 'Tarif', 'ID TKU', 'Tgl Pemotongan', 'Nama (hapus sebelum dipakai)', 'PPh 21 (pembanding)']];
        foreach ($baris as $b) {
            $isi[] = [$b['masa'], $b['tahun'], $b['status'], $b['nik'], $b['paspor'], $b['ptkp'], $b['posisi'], $b['fasilitas'], $b['kode'], $b['bruto'], (float) $b['tarif'], $b['idtku'], Carbon::parse($b['tanggal'])->format('d/m/Y'), $b['nama'], $b['pph']];
        }

        return $isi;
    }

    public static function bpmpXml(Perusahaan $c, array $baris): string
    {
        $d = new DOMDocument('1.0', 'utf-8');
        $d->formatOutput = true;
        $akar = $d->appendChild($d->createElement('MmPayrollBulk'));
        $akar->setAttribute('xmlns:xsi', 'http://www.w3.org/2001/XMLSchema-instance');
        $akar->appendChild($d->createElement('TIN', preg_replace('/\D/', '', (string) $c->npwp)));
        $daftar = $akar->appendChild($d->createElement('ListOfMmPayroll'));
        foreach ($baris as $b) {
            $x = $daftar->appendChild($d->createElement('MmPayroll'));
            $isi = ['TaxPeriodMonth' => $b['masa'], 'TaxPeriodYear' => $b['tahun'], 'CounterpartOpt' => $b['status'], 'CounterpartPassport' => $b['paspor'] ?: null, 'CounterpartTin' => preg_replace('/\D/', '', $b['nik']), 'StatusTaxExemption' => $b['ptkp'], 'Position' => $b['posisi'], 'TaxCertificate' => $b['fasilitas'],
                'TaxObjectCode' => $b['kode'], 'Gross' => $b['bruto'], 'Rate' => (string) (float) $b['tarif'], 'IDPlaceOfBusinessActivity' => $b['idtku'], 'WithholdingDate' => $b['tanggal']];
            foreach ($isi as $t => $v) {
                $e = $x->appendChild($d->createElement($t));
                $v === null ? $e->setAttribute('xsi:nil', 'true') : $e->appendChild($d->createTextNode((string) $v));
            }
        }

        return $d->saveXML();
    }

    /** Rincian setahun untuk bukti potong 1721-A1 / BPA1. */
    public static function a1(Karyawan $k, int $tahun): ?array
    {
        $slip = SlipGaji::with('slipRincian', 'periodeGaji')->where('karyawan_id', $k->id)->whereHas('periodeGaji', fn ($q) => $q->where('tahun', $tahun)->where('perusahaan_id', $k->perusahaan_id)->where('simulasi', false)->whereIn('status', ['disetujui', 'dibayar']))->get();
        $akhir = $slip->firstWhere('masa_terakhir', true);
        if (! $akhir) {
            return null;
        }
        $awal = SaldoPajakAwal::where('karyawan_id', $k->id)->where('tahun', $tahun)->first();
        $r = $slip->flatMap->slipRincian;
        $jml = fn (callable $f) => (int) $r->filter($f)->sum('nominal');
        $kena = fn ($x) => $x->jenis === 'pendapatan' && $x->kena_pajak;
        $gaji = $jml(fn ($x) => $kena($x) && $x->kode === 'POKOK') - $jml(fn ($x) => in_array($x->kode, ['ALPA', 'CUTI_POTONG'], true));
        $tunjPph = $jml(fn ($x) => $x->kode === 'TUNJ_PPH');
        $premi = $jml(fn ($x) => $x->jenis === 'perusahaan' && $x->kena_pajak);
        $natura = $jml(fn ($x) => $x->jenis === 'info' && $x->kena_pajak);
        $bonus = $jml(fn ($x) => $kena($x) && in_array($x->kode, ['THR', 'BONUS', 'TANTIEM', 'KOMISI', 'INSENTIF', 'INSENTIF_SHIFT'], true));
        $bruto = (int) $slip->sum('bruto_pajak') + (int) $awal?->bruto;
        $lain = $bruto - $gaji - $tunjPph - $premi - $natura - $bonus;
        $h = $akhir->hitungan['pajak'];
        $mulai = $k->tanggal_masuk->year === $tahun ? $k->tanggal_masuk->month : 1;

        return ['tahun' => $tahun, 'bulan_awal' => $mulai, 'bulan_akhir' => $akhir->periodeGaji->bulan, 'gaji' => $gaji, 'tunjangan_pph' => $tunjPph, 'tunjangan_lain' => $lain, 'honorarium' => 0, 'premi' => $premi, 'natura' => $natura, 'bonus' => $bonus, 'bruto' => $bruto,
            'biaya_jabatan' => $h['biaya_jabatan'], 'iuran_pensiun' => $h['iuran_pensiun'], 'zakat' => $h['zakat'], 'pengurang' => $h['biaya_jabatan'] + $h['iuran_pensiun'] + $h['zakat'], 'neto' => $h['neto'], 'neto_sebelumnya' => $h['neto_sebelumnya'], 'neto_setahun' => $h['neto_setahun'],
            'ptkp' => $h['ptkp'], 'pkp' => $h['pkp'], 'pph_setahun' => $h['pph_setahun'], 'pph_sebelumnya' => $h['pph_sebelumnya'], 'pph_terutang' => $h['pph_terutang'], 'pph_dipotong' => (int) $slip->sum('pph') + (int) $awal?->pph, 'pph_dtp' => (int) $slip->sum('pph_dtp') + (int) $awal?->pph_dtp,
            'status_ptkp' => $k->status_ptkp, 'gross_up' => $k->metode_pajak !== 'gross', 'disetahunkan' => $k->pajak_disetahunkan];
    }

    public static function bpa1Tabel(Perusahaan $c, int $tahun): array
    {
        $isi = [['Pemberi Kerja Selanjutnya', 'Masa Pajak Awal', 'Masa Pajak Akhir', 'Tahun Pajak', 'WNI/WNA', 'No. Paspor', 'NPWP', 'Status PTKP', 'Posisi', 'Kode Objek Pajak', 'Status Bukti Potong', 'Jumlah Bulan Bekerja', 'Gaji', 'Opsi Gross Up', 'Tunjangan PPh', 'Tunjangan Lainnya / Lembur', 'Honorarium', 'Asuransi', 'Natura', 'Tantiem, Bonus, Gratifikasi, THR', 'Iuran Pensiun atau Biaya THT/JHT', 'Zakat', 'Nomor Bukti Potong Sebelumnya', 'Fasilitas Pajak', 'PPh Pasal 21 Yang Telah Dipotong', 'ID TKU Pemotong', 'Tgl Pemotongan', 'Nama (hapus sebelum dipakai)']];
        foreach (Karyawan::with('jabatan')->where('perusahaan_id', $c->id)->orderBy('nama')->get() as $k) {
            if (! $a = self::a1($k, $tahun)) {
                continue;
            }
            $penuh = $a['bulan_awal'] === 1 && $a['bulan_akhir'] === 12;
            $isi[] = [$a['neto_sebelumnya'] ? 'Yes' : 'No', $a['bulan_awal'], $a['bulan_akhir'], $tahun, $k->kewarganegaraan === 'WNI' ? 'Resident' : 'Foreign', (string) $k->paspor, (string) ($k->nik_ktp ?: $k->npwp), $k->status_ptkp, mb_substr((string) $k->jabatan?->nama, 0, 50), '21-100-01',
                $a['disetahunkan'] ? 'Annualized' : ($penuh ? 'FullYear' : 'PartialYear'), $a['disetahunkan'] ? $a['bulan_akhir'] - $a['bulan_awal'] + 1 : '', $a['gaji'], $a['gross_up'] ? 'Yes' : 'No', $a['tunjangan_pph'], $a['tunjangan_lain'], $a['honorarium'], $a['premi'], $a['natura'], $a['bonus'], $a['iuran_pensiun'], $a['zakat'], '', $a['pph_dtp'] > 0 ? 'DTP' : 'N/A', 0,
                $c->nitku ?: preg_replace('/\D/', '', (string) $c->npwp).'000000', Carbon::create($tahun, $a['bulan_akhir'])->endOfMonth()->format('d/m/Y'), $k->nama];
        }

        return $isi;
    }

    /** Jurnal gaji berimbang. Debit beban, kredit utang. */
    public static function jurnal(PeriodeGaji $p): array
    {
        $akun = fn (string $k) => (string) Pengaturan::ambil($k);
        $debit = $kredit = [];
        $d = function (string $a, string $n, int $v) use (&$debit) {
            $debit["$a|$n"] = ($debit["$a|$n"] ?? 0) + $v;
        };
        $k = function (string $a, string $n, int $v) use (&$kredit) {
            $kredit["$a|$n"] = ($kredit["$a|$n"] ?? 0) + $v;
        };
        foreach ($p->slipGaji()->with('slipRincian', 'karyawan.pusatBiaya')->get() as $s) {
            $pusat = $s->karyawan->pusatBiaya?->kode;
            foreach ($s->slipRincian as $r) {
                $beban = $r->akun ?: $akun('akun_beban_gaji');
                $nama = trim(($r->akun ? $r->nama : 'Beban gaji').($pusat ? " ({$pusat})" : ''));
                if ($r->jenis === 'pendapatan') {
                    in_array($r->kode, ['PPH21', 'PPH_DTP'], true) ? $d($akun('akun_utang_pph'), 'Utang PPh 21', $r->nominal) : $d($beban, $nama, $r->nominal);
                } elseif ($r->jenis === 'potongan') {
                    match (true) {
                        $r->kode === 'PPH21' => $k($akun('akun_utang_pph'), 'Utang PPh 21', $r->nominal),
                        str_starts_with($r->kode, 'BPJS_') => $k($akun('akun_utang_bpjs'), 'Utang BPJS', $r->nominal),
                        in_array($r->kode, ['ANGSURAN', 'GAJI_MUKA'], true) => $k($akun('akun_piutang_karyawan'), 'Piutang karyawan', $r->nominal),
                        in_array($r->kode, ['ALPA', 'CUTI_POTONG'], true) => $d($akun('akun_beban_gaji'), 'Beban gaji'.($pusat ? " ({$pusat})" : ''), -$r->nominal),
                        default => $k($r->akun ?: $akun('akun_utang_gaji'), $r->akun ? $r->nama : 'Potongan lain', $r->nominal),
                    };
                } elseif ($r->jenis === 'perusahaan') {
                    $d($akun('akun_beban_bpjs'), 'Beban BPJS perusahaan', $r->nominal);
                    $k($akun('akun_utang_bpjs'), 'Utang BPJS', $r->nominal);
                }
            }
            $k($akun('akun_utang_gaji'), 'Utang gaji', $s->bersih);
        }
        $baris = [];
        foreach ($debit as $a => $v) {
            [$kode, $nama] = explode('|', $a, 2);
            $baris[] = ['akun' => $kode, 'nama' => $nama, 'debit' => $v, 'kredit' => 0];
        }
        foreach ($kredit as $a => $v) {
            [$kode, $nama] = explode('|', $a, 2);
            $baris[] = ['akun' => $kode, 'nama' => $nama, 'debit' => 0, 'kredit' => $v];
        }

        return $baris;
    }
}
