@php
    use App\Filament\Member\Resources\Events\Actions\ViewEventAction;
    use App\Filament\Member\Resources\Events\EventResource;
    use App\Support\EventTimes;

    $days = $month->days($events);
@endphp

<div class="space-y-4 p-4 sm:p-6" wire:loading.class="opacity-50" wire:target="month">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h2 class="text-lg font-semibold text-gray-950 dark:text-white" aria-live="polite">{{ $month->label() }}</h2>
            <p class="text-sm text-gray-500 dark:text-gray-400">Times are in {{ $month->timezone() }}</p>
        </div>

        <div class="flex items-center gap-2">
            <x-filament::icon-button icon="heroicon-m-chevron-left" color="gray" label="Previous month" wire:click="$set('month', '{{ $month->previous() }}')" />
            <x-filament::button size="sm" color="gray" wire:click="$set('month', null)">Today</x-filament::button>
            <x-filament::icon-button icon="heroicon-m-chevron-right" color="gray" label="Next month" wire:click="$set('month', '{{ $month->next() }}')" />
        </div>
    </div>

    @if (! collect($days)->contains(fn (array $day): bool => $day['inMonth'] && $day['events'] !== []))
        <p class="text-sm text-gray-500 dark:text-gray-400">No events this month.</p>
    @endif

    <div>
        <div aria-hidden="true" class="hidden grid-cols-7 pb-2 text-center text-xs font-medium text-gray-500 md:grid dark:text-gray-400">
            @foreach (array_slice($days, 0, 7) as $day)
                <span>{{ $day['date']->format('D') }}</span>
            @endforeach
        </div>

        {{-- A month grid, or on a phone only the month's days that have events. --}}
        <ol class="space-y-4 md:grid md:grid-cols-7 md:gap-px md:space-y-0 md:overflow-hidden md:rounded-lg md:bg-gray-200 md:ring-1 md:ring-gray-200 dark:md:bg-white/10 dark:md:ring-white/10">
            @foreach ($days as $day)
                <li
                    wire:key="day-{{ $day['date']->toDateString() }}"
                    @class([
                        'min-w-0 space-y-1 md:min-h-28 md:p-1.5',
                        'max-md:hidden' => ! $day['inMonth'] || $day['events'] === [],
                        'md:bg-white dark:md:bg-gray-900' => $day['inMonth'],
                        'md:bg-gray-50 dark:md:bg-gray-950' => ! $day['inMonth'],
                    ])
                >
                    <time
                        datetime="{{ $day['date']->toDateString() }}"
                        @if ($day['date']->isToday()) aria-current="date" @endif
                        class="block text-sm"
                    >
                        <span class="font-medium text-gray-950 md:sr-only dark:text-white">{{ $day['date']->format('l, F j') }}</span>
                        <span
                            aria-hidden="true"
                            @class([
                                'hidden size-6 items-center justify-center rounded-full text-xs md:inline-flex',
                                'bg-primary-600 font-semibold text-white' => $day['date']->isToday(),
                                'text-gray-700 dark:text-gray-200' => ! $day['date']->isToday() && $day['inMonth'],
                                'text-gray-500 dark:text-gray-400' => ! $day['date']->isToday() && ! $day['inMonth'],
                            ])
                        >{{ $day['date']->day }}</span>
                    </time>

                    @foreach ($day['events'] as $event)
                        @php
                            $starts = EventTimes::for($event, auth()->user())->start;
                            $state = EventResource::statusFor($event);
                            $registered = $state !== null && ! $event->isCancelled();
                        @endphp

                        <button
                            type="button"
                            wire:click="mountTableAction('{{ ViewEventAction::NAME }}', '{{ $event->getKey() }}')"
                            title="{{ $event->title }}"
                            @class([
                                'block w-full rounded-md px-2 text-start py-1.5 text-sm hover:underline focus-visible:outline-2 focus-visible:outline-primary-600 md:px-1.5 md:py-1 md:text-xs',
                                'bg-primary-600 text-white' => $registered,
                                'bg-primary-50 text-primary-800 dark:bg-white/10 dark:text-primary-200' => ! $registered,
                            ])
                        >
                            <span class="block">{{ $starts->isSameDay($day['date']) ? $starts->format('g:i A') : 'Continues' }}</span>
                            <span @class(['block font-medium md:line-clamp-2', 'line-through' => $event->isCancelled()])>{{ $event->title }}</span>
                            @if ($event->isCancelled())
                                <span class="block">Cancelled</span>
                            @endif
                            @if ($registered)
                                <span class="block">{{ $state->label() }}</span>
                            @endif
                        </button>
                    @endforeach
                </li>
            @endforeach
        </ol>
    </div>
</div>
