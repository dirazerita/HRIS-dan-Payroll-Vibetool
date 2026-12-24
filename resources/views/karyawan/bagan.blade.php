<x-tata judul="Bagan organisasi" :sub="$jumlah.' karyawan aktif, disusun dari atasan langsung'">
<div class="kartu overflow-x-auto p-5" tabindex="0"><ul class="space-y-2">@forelse ($anak[0] ?? [] as $k)@include('karyawan.cabang', ['k' => $k, 'dalam' => 0])@empty<x-kosong judul="Belum ada karyawan" />@endforelse</ul></div>
</x-tata>
