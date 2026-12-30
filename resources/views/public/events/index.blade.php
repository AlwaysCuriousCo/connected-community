@php($route = $showsPast ? 'events.past' : 'events.index')

<x-layouts.public :title="$showsPast ? 'Past events' : 'Events'">
    <div class="py-8">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <flux:heading size="xl" level="1">Events</flux:heading>
            <flux:button size="sm" icon="calendar-days" :href="route('sign-in', ['next' => route('events.subscribe', absolute: false)])">Subscribe to the calendar</flux:button>
        </div>

        <flux:navbar class="mt-2 -ms-3">
            <flux:navbar.item :href="route('events.index')" :current="! $showsPast" wire:navigate>Upcoming</flux:navbar.item>
            <flux:navbar.item :href="route('events.past')" :current="$showsPast" wire:navigate>Past</flux:navbar.item>
        </flux:navbar>

        @foreach ($taxonomies as $taxonomy)
            @php($current = $selected->get($taxonomy->slug))
            @php($others = $selected->except($taxonomy->slug)->map->slug->all())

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

        <div class="mt-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            @forelse ($events as $event)
                <x-event-card :event="$event" />
            @empty
                <flux:text>{{ 'No '.($showsPast ? 'past' : 'upcoming').' events'.($selected->isEmpty() ? '' : ' match these filters').'.' }}</flux:text>
            @endforelse
        </div>

        <div class="mt-6">{{ $events->links() }}</div>
    </div>
</x-layouts.public>
