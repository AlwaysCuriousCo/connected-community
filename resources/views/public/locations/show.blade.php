@use(App\Enums\LocationDetail)
@use(App\Enums\LocationLinkType)

@php($showDescription = $location->showsPublicly(LocationDetail::Description))

<x-layouts.public :title="$location->name">
    <x-slot:head>
        <x-share-meta
            :title="$location->name"
            :url="route('locations.show', $location)"
            :description="$showDescription ? $location->description : collect(['Upcoming events at '.$location->name, $location->address])->filter()->join(', ')"
        />
    </x-slot:head>

    <div class="py-8">
        <flux:heading size="xl" level="1">{{ $location->name }}</flux:heading>

        @if ($mapUrl = $location->mapUrl())
            <flux:link :href="$mapUrl" external class="mt-2 inline-block">{{ $location->address }}</flux:link>
        @endif

        @if ($showDescription)
            <flux:text class="mt-4 max-w-2xl whitespace-pre-line text-base">{{ $location->description }}</flux:text>
        @endif

        @if (collect(LocationDetail::cases())->contains(fn (LocationDetail $detail) => $detail !== LocationDetail::Description && $location->showsPublicly($detail)))
            <div class="mt-4 flex flex-wrap gap-x-6 gap-y-2">
                @if ($location->showsPublicly(LocationDetail::Phone))
                    <flux:link href="tel:{{ preg_replace('/[^\d+]/', '', $location->contact_phone) }}">{{ $location->contact_phone }}</flux:link>
                @endif
                @if ($location->showsPublicly(LocationDetail::Email))
                    <flux:link href="mailto:{{ $location->contact_email }}">{{ $location->contact_email }}</flux:link>
                @endif
                @if ($location->showsPublicly(LocationDetail::Links))
                    @foreach ($location->links as $link)
                        <flux:link :href="$link['url']" external>{{ (LocationLinkType::tryFrom($link['type']) ?? LocationLinkType::Other)->getLabel() }}</flux:link>
                    @endforeach
                @endif
            </div>
        @endif

        <flux:heading size="lg" level="2" class="mt-8">Upcoming events</flux:heading>

        {{-- Shown whether or not any are hidden, so it never gives away where a members-only event is. --}}
        @unless (auth()->user()?->isMember())
            <flux:text class="mt-1">
                Members-only events are listed here for members.
                @guest
                    <flux:link :href="route('sign-in', ['next' => request()->getRequestUri()])">Sign in</flux:link>
                @endguest
            </flux:text>
        @endunless

        <div class="mt-4 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            @forelse ($events as $event)
                <x-event-card :event="$event" />
            @empty
                <flux:text>No upcoming events here.</flux:text>
            @endforelse
        </div>

        <div class="mt-6">{{ $events->links() }}</div>
    </div>
</x-layouts.public>
