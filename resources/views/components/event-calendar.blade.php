{{--
    A month of events for the public site. The member panel has its own in
    filament/member/events/calendar, because the two use different CSS builds;
    both get their days from App\Support\EventMonth.
--}}
@props(['month', 'events', 'query' => []])

@php($days = $month->days($events))

<section aria-labelledby="calendar-month" {{ $attributes->class('space-y-4') }}>
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <flux:heading size="lg" level="2" id="calendar-month">{{ $month->label() }}</flux:heading>
            <flux:text>Times are in {{ $month->timezone() }}</flux:text>
        </div>

        {{-- Months go on forever, so search engines should not follow these. --}}
        <div class="flex items-center gap-2">
            <flux:button size="sm" variant="ghost" icon="chevron-left" aria-label="Previous month" rel="nofollow" :href="route('events.index', [...$query, 'month' => $month->previous()])" wire:navigate />
            <flux:button size="sm" :href="route('events.index', $query)" wire:navigate>Today</flux:button>
            <flux:button size="sm" variant="ghost" icon="chevron-right" aria-label="Next month" rel="nofollow" :href="route('events.index', [...$query, 'month' => $month->next()])" wire:navigate />
        </div>
    </div>

    @if (! collect($days)->contains(fn (array $day): bool => $day['inMonth'] && $day['events'] !== []))
        <flux:text>No events this month.</flux:text>
    @endif

    <div>
        <div aria-hidden="true" class="hidden grid-cols-7 pb-2 text-center text-xs font-medium text-zinc-500 md:grid dark:text-zinc-400">
            @foreach (array_slice($days, 0, 7) as $day)
                <span>{{ $day['date']->format('D') }}</span>
            @endforeach
        </div>

        {{-- A month grid, or on a phone only the month's days that have events. --}}
        <ol class="space-y-4 md:grid md:grid-cols-7 md:gap-px md:space-y-0 md:overflow-hidden md:rounded-lg md:bg-zinc-200 md:ring-1 md:ring-zinc-200 dark:md:bg-zinc-700 dark:md:ring-zinc-700">
            @foreach ($days as $day)
                <li @class([
                    'min-w-0 space-y-1 md:min-h-28 md:p-1.5',
                    'max-md:hidden' => ! $day['inMonth'] || $day['events'] === [],
                    'md:bg-white dark:md:bg-zinc-900' => $day['inMonth'],
                    'md:bg-zinc-50 dark:md:bg-zinc-950' => ! $day['inMonth'],
                ])>
                    <time
                        datetime="{{ $day['date']->toDateString() }}"
                        @if ($day['date']->isToday()) aria-current="date" @endif
                        class="block text-sm"
                    >
                        <span class="font-medium text-zinc-950 md:sr-only dark:text-white">{{ $day['date']->format('l, F j') }}</span>
                        <span
                            aria-hidden="true"
                            @class([
                                'hidden size-6 items-center justify-center rounded-full text-xs md:inline-flex',
                                'bg-brand-600 font-semibold text-white' => $day['date']->isToday(),
                                'text-zinc-700 dark:text-zinc-200' => ! $day['date']->isToday() && $day['inMonth'],
                                'text-zinc-500 dark:text-zinc-400' => ! $day['date']->isToday() && ! $day['inMonth'],
                            ])
                        >{{ $day['date']->day }}</span>
                    </time>

                    @foreach ($day['events'] as $event)
                        @php($starts = \App\Support\EventTimes::for($event, auth()->user())->start)

                        <a
                            href="{{ route('events.show', $event) }}"
                            wire:navigate
                            title="{{ $event->title }}"
                            class="block rounded-md bg-brand-50 px-2 py-1.5 text-sm text-brand-800 hover:underline focus-visible:outline-2 focus-visible:outline-brand-600 md:px-1.5 md:py-1 md:text-xs dark:bg-zinc-800 dark:text-brand-200"
                        >
                            <span class="block">{{ $starts->isSameDay($day['date']) ? $starts->format('g:i A') : 'Continues' }}</span>
                            <span @class(['block font-medium md:line-clamp-2', 'line-through' => $event->isCancelled()])>{{ $event->title }}</span>
                            @if ($event->isCancelled())
                                <span class="block">Cancelled</span>
                            @endif
                        </a>
                    @endforeach
                </li>
            @endforeach
        </ol>
    </div>
</section>
