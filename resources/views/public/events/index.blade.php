<x-layouts.public title="Events">
    <div class="py-8">
        <flux:heading size="xl" level="1">Events</flux:heading>

        @foreach ($taxonomies as $taxonomy)
            @php($current = $selected->get($taxonomy->slug))
            @php($others = $selected->except($taxonomy->slug)->map->slug->all())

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

        <div class="mt-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            @forelse ($events as $event)
                <x-event-card :event="$event" />
            @empty
                <flux:text>{{ $selected->isEmpty() ? 'No upcoming events.' : 'No upcoming events match these filters.' }}</flux:text>
            @endforelse
        </div>

        <div class="mt-6">{{ $events->links() }}</div>
    </div>
</x-layouts.public>
