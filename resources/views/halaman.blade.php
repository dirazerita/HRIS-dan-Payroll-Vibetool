@if ($paginator->hasPages())
<nav class="flex items-center gap-1" aria-label="Halaman">
  @if ($paginator->onFirstPage())<span class="tombol tombol-2 opacity-50" aria-disabled="true" role="link">Sebelumnya</span>@else<a class="tombol tombol-2" href="{{ $paginator->previousPageUrl() }}">Sebelumnya</a>@endif
  <span class="px-3">{{ $paginator->currentPage() }} dari {{ $paginator->lastPage() }}</span>
  @if ($paginator->hasMorePages())<a class="tombol tombol-2" href="{{ $paginator->nextPageUrl() }}">Berikutnya</a>@else<span class="tombol tombol-2 opacity-50" aria-disabled="true" role="link">Berikutnya</span>@endif
</nav>
@endif
