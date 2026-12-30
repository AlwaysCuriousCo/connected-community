@props(['event'])

@php($times = \App\Support\EventTimes::for($event, auth()->user()))

<a href="{{ route('events.show', $event) }}" wire:navigate class="group flex gap-4 py-4 sm:items-center">
    <div aria-hidden="true" class="flex size-14 shrink-0 flex-col items-center justify-center rounded-lg bg-brand-50 text-brand-700 dark:bg-zinc-800 dark:text-brand-300">
        <span class="text-xs font-medium">{{ $times->start->format('M') }}</span>
        <span class="text-xl leading-none font-semibold">{{ $times->start->day }}</span>
    </div>

    <div class="min-w-0 flex-1 space-y-1">
        <div class="flex flex-wrap items-center gap-2">
            <flux:heading size="lg" class="group-hover:underline">{{ $event->title }}</flux:heading>
            @foreach ($event->terms as $term)
                <flux:badge size="sm">{{ $term->name }}</flux:badge>
            @endforeach
            @if ($event->isCancelled())
                <flux:badge size="sm" color="red">Cancelled</flux:badge>
            @endif
            @if ($event->members_only)
                <flux:badge size="sm" color="amber">Members</flux:badge>
            @endif
        </div>

        <flux:text>
            {{ $times->short() }}
            @if ($event->location)
                · <x-event-place :$event />
            @endif
        </flux:text>

        <flux:text class="font-medium sm:hidden">{{ $event->priceLabel() }}</flux:text>
    </div>

    <flux:text class="hidden font-medium sm:block">{{ $event->priceLabel() }}</flux:text>
</a>
