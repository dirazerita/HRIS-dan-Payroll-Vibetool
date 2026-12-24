@props(['judul', 'isi' => null])
<div {{ $attributes->merge(['class' => 'px-6 py-12 text-center']) }}><p class="font-semibold">{{ $judul }}</p>@if ($isi)<p class="mt-1 text-sm text-tinta-2">{{ $isi }}</p>@endif<div class="mt-4">{{ $slot }}</div></div>
