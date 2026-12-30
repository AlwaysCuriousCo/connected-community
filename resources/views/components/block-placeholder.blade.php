{{-- Stands in for missing media or an empty column. For editors only: visitors never get it. --}}
@props(['icon' => 'photo', 'label'])
<div {{ $attributes->class('flex flex-col items-center justify-center gap-2 rounded-2xl border-2 border-dashed border-zinc-300 bg-zinc-100 p-4 text-center text-zinc-500 dark:border-zinc-600 dark:bg-zinc-800 dark:text-zinc-400') }}>
    <x-dynamic-component :component="'heroicon-o-'.$icon" class="size-8" />
    <span class="text-xs font-medium">{{ $label }}</span>
</div>
