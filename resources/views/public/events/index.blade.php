<x-layouts.public title="Events">
    <div class="py-8">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <flux:heading size="xl" level="1">Events</flux:heading>

            <nav aria-label="View">
                <flux:button.group>
                    @foreach (App\Enums\EventView::cases() as $option)
                        <flux:button
                            size="sm"
                            :variant="$option === $view ? 'primary' : 'outline'"
                            :icon="$option->fluxIcon()"
                            :href="route('events.index', [...$selected->map->slug->all(), 'view' => $option->value])"
                            :aria-current="$option === $view ? 'true' : null"
                            wire:navigate
                        >{{ $option->getLabel() }}</flux:button>
                    @endforeach
                </flux:button.group>
            </nav>
        </div>

        @foreach ($taxonomies as $taxonomy)
            @php($current = $selected->get($taxonomy->slug))
            @php($others = [...$selected->except($taxonomy->slug)->map->slug->all(), ...$keep])

            <nav aria-label="{{ $taxonomy->name }}" class="mt-4 flex flex-wrap items-center gap-2">
                @if ($taxonomies->count() > 1)
                    <flux:text class="font-medium">{{ $taxonomy->name }}</flux:text>
                @endif
                <flux:button size="sm" :variant="$current ? 'ghost' : 'primary'" :href="route('events.index', $others)" wire:navigate>All</flux:button>
                @foreach ($taxonomy->terms as $term)
                    <flux:button size="sm" :variant="$term->is($current) ? 'primary' : 'ghost'" :href="route('events.index', [...$others, $taxonomy->slug => $term->slug])" wire:navigate>
                        {{ $term->name }}
                    </flux:button>
                @endforeach
            </nav>
        @endforeach

        @if ($month)
            <x-event-calendar :$month :$events :query="[...$selected->map->slug->all(), 'view' => $view->value]" class="mt-6" />
        @elseif ($events->isEmpty())
            <flux:text class="mt-6">{{ $selected->isEmpty() ? 'No upcoming events.' : 'No upcoming events match these filters.' }}</flux:text>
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
