<div class="kartu p-5"><h2>Persetujuan</h2><ol class="mt-3 space-y-3">
@foreach ($langkah as $l)<li class="flex flex-wrap items-start gap-x-3 gap-y-1"><x-status :nilai="$l->status" /><div class="min-w-0"><p class="font-medium">{{ $l->penyetuju?->nama ?? 'Tim '.($l->peran?->nama ?? 'HR') }}</p>@if ($l->diputus_pada)<p class="text-sm text-tinta-2">{{ $l->diputusOleh?->nama }}, {{ tgl_jam($l->diputus_pada) }}</p>@endif @if ($l->catatan)<p class="text-sm">{{ $l->catatan }}</p>@endif</div></li>@endforeach
</ol></div>
