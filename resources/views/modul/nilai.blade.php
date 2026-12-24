@php $t = $k->teks($x); $v = $x->{$k->nama}; @endphp
@if ($t === '')<span class="text-tinta-3">Belum diisi</span>
@elseif ($k->rahasia())<span class="angka">{{ mb_strlen((string) $v) > 4 ? str_repeat('•', 6).mb_substr((string) $v, -4) : '••••' }}</span>
@elseif ($k->tipe === 'berkas')<a class="tombol-teks" href="/berkas/{{ $m->kunci }}/{{ $x->id }}/{{ $k->nama }}" target="_blank" rel="noopener"><x-ikon nama="berkas" kelas="size-4" />Buka berkas</a>
@elseif ($k->tipe === 'gambar')<a href="/berkas/{{ $m->kunci }}/{{ $x->id }}/{{ $k->nama }}" target="_blank" rel="noopener"><img src="/berkas/{{ $m->kunci }}/{{ $x->id }}/{{ $k->nama }}" alt="{{ $k->label }}" class="max-h-44 rounded-lg border border-garis"></a>
@elseif ($k->tipe === 'tautan')<a class="tombol-teks break-all" href="{{ $v }}" target="_blank" rel="noopener noreferrer">{{ $v }}</a>
@elseif ($k->nama === 'status')<x-status :nilai="$v" :label="$t" />
@elseif ($k->tipe === 'baris')<ol class="list-decimal space-y-1 pl-5">@foreach ((array) $v as $b)<li>{{ collect($b)->map(fn ($y, $n) => is_array($y) ? implode(' / ', $y) : (($k->isi[$n]->pilihan ?? [])[$y] ?? $y))->filter(fn ($y) => $y !== '' && $y !== 0.0 && $y !== false && $y !== 0)->implode(' · ') }}</li>@endforeach</ol>
@elseif ($k->tipe === 'minggu')@php $s = \App\Models\Shift::whereIn('id', array_filter((array) $v))->pluck('nama', 'id'); @endphp<ul class="space-y-0.5">@foreach (['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu', 'Minggu'] as $i => $h)<li><span class="inline-block w-16 text-tinta-2">{{ $h }}</span>{{ $s[$v[$i + 1] ?? 0] ?? 'Libur' }}</li>@endforeach</ul>
@elseif (in_array($k->tipe, ['teksarea']))<div class="prosa whitespace-pre-line">{{ $t }}</div>
@else<span class="{{ $k->berupaAngka() ? 'angka' : '' }}">{{ $t }}</span>@endif
