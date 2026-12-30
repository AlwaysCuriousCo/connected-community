@php($media = collect($data['items'] ?? [])
    ->map(fn (array $row) => ['media' => $page->blockMedia($row['key'] ?? '')->first(), 'alt' => $row['alt'] ?? '', 'caption' => $row['caption'] ?? '', 'link' => $row['link'] ?? null])
    ->filter(fn (array $row) => $row['media'] !== null || ($editable ?? false)))
@php($contain = ($data['fit'] ?? 'cover') === 'contain')
@if ($media->isNotEmpty())
    <div class="grid grid-cols-2 gap-4 md:grid-cols-3">
        @foreach ($media as $row)
            <figure class="space-y-1">
                @if ($row['media'])
                <a href="{{ filled($row['link']) ? $row['link'] : $row['media']->getUrl() }}" @if (blank($row['link']) || preg_match('#^https?:#i', $row['link'])) target="_blank" rel="noopener" @endif>
                    {{-- Logos get a white mat in both themes: most are drawn for white paper.
                         They use the original file, as the JPEG conversions turn transparency black. --}}
                    <img src="{{ ! $contain && $row['media']->hasGeneratedConversion('card') ? $row['media']->getUrl('card') : $row['media']->getUrl() }}"
                         alt="{{ $row['alt'] }}" loading="lazy" class="aspect-[4/3] w-full rounded-xl {{ $contain ? 'border border-zinc-200 bg-white object-contain p-4 dark:border-zinc-700' : 'object-cover' }}">
                </a>
                @else
                    <x-block-placeholder label="Image goes here, hidden from visitors" class="aspect-[4/3] w-full" />
                @endif
                @if (filled($row['caption']))
                    <figcaption class="text-center text-xs text-zinc-500 dark:text-zinc-400">{{ $row['caption'] }}</figcaption>
                @endif
            </figure>
        @endforeach
    </div>
@endif
