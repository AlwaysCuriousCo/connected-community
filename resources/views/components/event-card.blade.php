@props(['event'])

@php($detailsVisible = $event->detailsVisibleTo(auth()->user()))

<a href="{{ route('events.show', $event) }}" wire:navigate class="block">
    <flux:card class="h-full space-y-2 transition hover:border-accent">
        <x-cover :url="$detailsVisible ? $event->coverUrl('card') : null" />

        <div class="flex flex-wrap items-center gap-2">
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

        <flux:heading size="lg">{{ $event->title }}</flux:heading>

        <flux:text>
            {{ \App\Support\EventTimes::for($event, auth()->user())->short() }}
            @if ($event->location)
                <br>
                @if ($event->locationVisibleTo(auth()->user()))
                    {{ $event->location->name }}
                @else
                    {{ auth()->guest() ? 'Sign in to see the location' : 'Location shown to members' }}
                @endif
            @endif
        </flux:text>

        <flux:text class="font-medium">{{ $event->priceLabel() }}</flux:text>
    </flux:card>
</a>
