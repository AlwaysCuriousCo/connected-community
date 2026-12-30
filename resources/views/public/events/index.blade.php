@php($route = $showsPast ? 'events.past' : 'events.index')

<x-layouts.public :title="$showsPast ? 'Past events' : 'Events'">
    <div class="py-8">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <flux:heading size="xl" level="1">Events</flux:heading>

            <div class="flex flex-wrap items-center gap-3">
                <flux:button size="sm" variant="ghost" icon="calendar-days" :href="route('sign-in', ['next' => route('events.subscribe', absolute: false)])">Subscribe</flux:button>
                <nav aria-label="View">
                    <flux:button.group>
                        @foreach (App\Enums\EventView::cases() as $option)
                            <flux:button
                                size="sm"
                                :variant="$option === $view ? 'primary' : 'outline'"
                                :icon="$option->fluxIcon()"
                                :href="route($option === App\Enums\EventView::Calendar ? 'events.index' : $route, [...$selected->map->slug->all(), 'view' => $option->value])"
                                :aria-current="$option === $view ? 'true' : null"
                                wire:navigate
                            >{{ $option->getLabel() }}</flux:button>
                        @endforeach
                    </flux:button.group>
                </nav>
            </div>
        </div>

        @unless ($month)
            <flux:navbar class="mt-2 -ms-3">
                <flux:navbar.item :href="route('events.index', $keep)" :current="! $showsPast" wire:navigate>Upcoming</flux:navbar.item>
                <flux:navbar.item :href="route('events.past', $keep)" :current="$showsPast" wire:navigate>Past</flux:navbar.item>
            </flux:navbar>
        @endunless

        @foreach ($taxonomies as $taxonomy)
            @php($current = $selected->get($taxonomy->slug))
            @php($others = [...$selected->except($taxonomy->slug)->map->slug->all(), ...$keep])

            <nav aria-label="{{ $taxonomy->name }}" class="mt-4 flex flex-wrap items-center gap-2">
                @if ($taxonomies->count() > 1)
                    <flux:text class="font-medium">{{ $taxonomy->name }}</flux:text>
                @endif
                <flux:button size="sm" :variant="$current ? 'ghost' : 'primary'" :href="route($route, $others)" wire:navigate>All</flux:button>
                @foreach ($taxonomy->terms as $term)
                    <flux:button size="sm" :variant="$term->is($current) ? 'primary' : 'ghost'" :href="route($route, [...$others, $taxonomy->slug => $term->slug])" wire:navigate>
                        {{ $term->name }}
                    </flux:button>
                @endforeach
            </nav>
        @endforeach

        @if ($month)
            <x-event-calendar :$month :$events :query="[...$selected->map->slug->all(), 'view' => $view->value]" class="mt-6" />
        @elseif ($events->isEmpty())
            <flux:text class="mt-6">{{ 'No '.($showsPast ? 'past' : 'upcoming').' events'.($selected->isEmpty() ? '' : ' match these filters').'.' }}</flux:text>
        @elseif ($view === App\Enums\EventView::List)
            <ul class="mt-6 divide-y divide-zinc-200 border-y border-zinc-200 dark:divide-zinc-700 dark:border-zinc-700">
                @foreach ($events as $event)
                    <li><x-event-row :$event /></li>
                @endforeach
            </ul>
        @else
            <div class="mt-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($events as $event)
                    <x-event-card :$event />
                @endforeach
            </div>
        @endif

        @unless ($month)
            <div class="mt-6">{{ $events->links() }}</div>
        @endunless
    </div>
</x-layouts.public>
