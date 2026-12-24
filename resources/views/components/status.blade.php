@props(['nilai', 'label' => null])
@php
$jenis = match (true) {
    in_array($nilai, ['disetujui', 'aktif', 'hadir', 'dibayar', 'lunas', 'selesai', 'tayang', 'terbit', 'lulus', 'tercapai', 'diterima', 'baik', 'dibuka', 'tersedia', 'terkirim', 'siap'], true) => 'lencana-baik',
    in_array($nilai, ['diajukan', 'menunggu', 'telat', 'berisiko', 'ditunda', 'SP1', 'SP2', 'sedang', 'dihitung', 'perbaikan', 'kalibrasi', 'ditahan'], true) => 'lencana-ingat',
    in_array($nilai, ['ditolak', 'alpa', 'SP3', 'tinggi', 'berat', 'fatal', 'gagal', 'dihapus', 'tidak_lulus', 'darurat', 'keluar'], true) => 'lencana-bahaya',
    in_array($nilai, ['berjalan', 'terjadwal', 'dikerjakan', 'cuti', 'dipakai', 'wawancara', 'penawaran', 'ditinjau'], true) => 'lencana-info',
    default => '',
};
@endphp
@if (filled($nilai))<span class="lencana {{ $jenis }}">{{ $label ?? \Illuminate\Support\Str::ucfirst(str_replace('_', ' ', $nilai)) }}</span>@endif
