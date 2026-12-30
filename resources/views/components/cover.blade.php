@props(['url' => null, 'icon' => 'calendar-days', 'banner' => false])

{{-- A cover image, or a branded panel without one. Decorative: the title always sits next to it. --}}
@if ($url)
    <img
        src="{{ $url }}"
        alt=""
        @unless ($banner) loading="lazy" @endunless
        {{ $attributes->class(['w-full rounded-lg bg-zinc-100 dark:bg-zinc-800', $banner ? 'max-h-128 object-contain' : 'aspect-video object-cover']) }}
    >
@else
    <div
        aria-hidden="true"
        {{ $attributes->class(['flex w-full flex-col items-center justify-center gap-2 rounded-lg bg-brand-50 p-4 text-center text-brand-700 dark:bg-zinc-800 dark:text-brand-300', $banner ? 'h-40' : 'aspect-video']) }}
    >
        <flux:icon :name="$icon" class="size-8" />
        <span class="text-sm font-medium">{{ config('app.name') }}</span>
    </div>
@endif
