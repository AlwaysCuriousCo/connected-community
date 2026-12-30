@php($cover = $getRecord()->detailsVisibleTo(auth()->user()) ? $getRecord()->coverUrl('card') : null)

{{-- Decorative: the title is always next to it. --}}
@if ($cover)
    <img src="{{ $cover }}" alt="" loading="lazy" class="aspect-video w-full rounded-lg bg-gray-100 object-cover dark:bg-gray-800">
@else
    <div aria-hidden="true" class="flex aspect-video w-full items-center justify-center rounded-lg bg-primary-50 text-primary-700 dark:bg-gray-800 dark:text-primary-300">
        <x-filament::icon icon="heroicon-o-calendar-days" class="size-8" />
    </div>
@endif
