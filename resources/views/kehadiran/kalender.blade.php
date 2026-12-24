<x-tata judul="Kalender cuti tim"><x-slot:aksi>@include('kehadiran.bulan')</x-slot:aksi>
@include('kehadiran.petak', ['tampilJenis' => true])
</x-tata>
