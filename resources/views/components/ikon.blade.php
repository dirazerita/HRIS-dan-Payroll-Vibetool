@props(['nama', 'kelas' => 'size-5'])
@php
$p = [
 'beranda' => '<path d="M3 10.5 12 3l9 7.5V20a1 1 0 0 1-1 1h-5v-7H9v7H4a1 1 0 0 1-1-1z"/>',
 'orang' => '<circle cx="9" cy="8" r="4"/><path d="M2 21a7 7 0 0 1 14 0M17 4.5a4 4 0 0 1 0 7M22 21a7 7 0 0 0-4-6.3"/>',
 'jam' => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3.5 2"/>',
 'kalender' => '<rect x="3" y="4.5" width="18" height="16" rx="2"/><path d="M3 9.5h18M8 2.5v4M16 2.5v4"/>',
 'uang' => '<rect x="2.5" y="6" width="19" height="12" rx="2"/><circle cx="12" cy="12" r="2.6"/><path d="M6 12h.01M18 12h.01"/>',
 'dompet' => '<path d="M20 8V6a2 2 0 0 0-2-2H5a2 2 0 0 0 0 4h14a2 2 0 0 1 2 2v8a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V6"/><path d="M17 14h.01"/>',
 'cari' => '<circle cx="11" cy="11" r="7"/><path d="m20.5 20.5-4.4-4.4"/>',
 'lonceng' => '<path d="M6 9a6 6 0 1 1 12 0c0 6 2.5 7 2.5 7h-17S6 15 6 9M10 20a2.2 2.2 0 0 0 4 0"/>',
 'gedung' => '<rect x="5" y="3" width="14" height="18" rx="1.5"/><path d="M9 7.5h.01M15 7.5h.01M9 11.5h.01M15 11.5h.01M10 21v-4.5h4V21"/>',
 'tas' => '<rect x="3" y="7" width="18" height="13" rx="2"/><path d="M8.5 7V5a2 2 0 0 1 2-2h3a2 2 0 0 1 2 2v2M3 12.5h18"/>',
 'target' => '<circle cx="12" cy="12" r="9"/><circle cx="12" cy="12" r="5"/><circle cx="12" cy="12" r="1"/>',
 'buku' => '<path d="M12 6.5C10 4.8 7 4.5 3 4.5v14c4 0 7 .3 9 2 2-1.700 5-2 9-2v-14c-4 0-7 .3-9 2zM12 6.500v14"/>',
 'bicara' => '<path d="M20.500 15a2 2 0 0 1-2 2H8l-4.500 4V5.500a2 2 0 0 1 2-2h13a2 2 0 0 1 2 2z"/>',
 'kotak' => '<path d="m12 2.500 9 5v9l-9 5-9-5v-9zM3.300 7.700 12 12.500l8.700-4.800M12 12.500v9"/>',
 'grafik' => '<path d="M4 20V10M10 20V4M16 20v-7M21 20H3"/>',
 'atur' => '<path d="M4 7h9M17 7h3M4 17h3M11 17h9"/><circle cx="15" cy="7" r="2"/><circle cx="9" cy="17" r="2"/>',
 'centang' => '<path d="m4.500 12.500 5 5 10-11"/>', 'silang' => '<path d="M6 6l12 12M18 6 6 18"/>', 'tambah' => '<path d="M12 5v14M5 12h14"/>',
 'panah' => '<path d="m9 5.500 6.500 6.500L9 18.500"/>', 'bawah' => '<path d="m5.500 9 6.500 6.500L18.500 9"/>', 'menu' => '<path d="M4 6.500h16M4 12h16M4 17.500h16"/>',
 'unduh' => '<path d="M12 3.500v12M7 11l5 5 5-5M4 20.500h16"/>', 'unggah' => '<path d="M12 16V4M7 8.500l5-5 5 5M4 20.500h16"/>',
 'ingat' => '<path d="M12 3.500 22 20.500H2zM12 10v4.500M12 17.500h.01"/>', 'kunci' => '<rect x="4.500" y="11" width="15" height="10" rx="2"/><path d="M8 11V7.500a4 4 0 0 1 8 0V11"/>',
 'keluar' => '<path d="M14 4h4a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2h-4M10 16.500 5.500 12 10 7.500M6 12h9"/>', 'peta' => '<path d="M12 21.500s7-6.300 7-11.500a7 7 0 1 0-14 0c0 5.200 7 11.500 7 11.500z"/><circle cx="12" cy="10" r="2.500"/>',
 'berkas' => '<path d="M14 2.500H6.500A1.500 1.500 0 0 0 5 4v16a1.500 1.500 0 0 0 1.500 1.500h11A1.500 1.500 0 0 0 19 20V7.500zM14 2.500v5h5M8.500 13h7M8.500 17h5"/>',
 'pensil' => '<path d="M4 20.500l1-4.500L16.500 4.500a2 2 0 0 1 3 0 2 2 0 0 1 0 3L8 19z"/>', 'hapus' => '<path d="M4 6.500h16M9 6.500V4h6v2.500M6 6.500 7 21h10l1-14.500"/>', 'hati' => '<path d="M12 20.500S3.500 15.500 3.500 9.300A4.700 4.700 0 0 1 12 6.700a4.700 4.700 0 0 1 8.500 2.600c0 6.200-8.500 11.200-8.500 11.200z"/>',
 'bintang' => '<path d="m12 3 2.700 5.700 6.300.8-4.600 4.300 1.200 6.200L12 17l-5.600 3 1.200-6.200L3 9.500l6.300-.8z"/>', 'perisai' => '<path d="M12 2.500 20 5.500v6c0 5-3.400 8.400-8 10-4.600-1.600-8-5-8-10v-6z"/>', 'cetak' => '<path d="M7 8.500V3h10v5.500M7 17.500H4.500V10a1.500 1.500 0 0 1 1.500-1.500h12a1.500 1.500 0 0 1 1.500 1.500v7.500H17M7 14.500h10V21H7z"/>',
][$nama] ?? '<circle cx="12" cy="12" r="8"/>';
@endphp
<svg {{ $attributes->merge(['class' => $kelas.' shrink-0']) }} viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">{!! $p !!}</svg>
