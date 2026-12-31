@php($detailsVisible = $event->detailsVisibleTo(auth()->user()))
@php($times = \App\Support\EventTimes::for($event, auth()->user()))

<x-layouts.public :title="$event->title">
    <x-slot:head>
        <x-share-meta
            :title="$event->title"
            :url="route('events.show', $event)"
            :description="$detailsVisible ? $event->summary : 'Members-only event on '.$event->starts_at->format('l, F j, Y')"
            :body="$detailsVisible ? $event->body : null"
            :image="$detailsVisible ? $event->coverUrl() : null"
        />
    </x-slot:head>

    <div class="grid gap-8 py-8 lg:grid-cols-3 lg:grid-rows-[auto_1fr]">
        <article class="space-y-4 lg:col-span-2">
            <x-cover banner :url="$detailsVisible ? $event->coverUrl() : null" />

            <div class="flex flex-wrap items-center gap-2">
                @foreach ($event->terms as $term)
                    <flux:badge size="sm">{{ $term->name }}</flux:badge>
                @endforeach
                @if ($event->members_only)
                    <flux:badge size="sm" color="amber">Members only</flux:badge>
                @endif
            </div>

            <flux:heading size="xl" level="1">{{ $event->title }}</flux:heading>

            @if ($event->isCancelled())
                <flux:callout variant="danger" icon="x-circle" heading="This event is cancelled">
                    @if ($detailsVisible && $event->cancellation_note)
                        <flux:callout.text>{{ $event->cancellation_note }}</flux:callout.text>
                    @endif
                </flux:callout>
            @endif

            @if ($detailsVisible)
                @if ($event->summary)
                    <flux:text class="text-base">{{ $event->summary }}</flux:text>
                @endif

                <div class="space-y-4 leading-relaxed [&_a]:underline [&_ul]:list-disc [&_ul]:ps-6">
                    {!! str($event->body)->sanitizeHtml() !!}
                </div>
            @else
                <flux:callout icon="lock-closed" heading="This event is for members">
                    <flux:callout.text>
                        @guest
                            <flux:callout.link :href="route('sign-in', ['next' => route('events.show', $event, absolute: false)])">Sign in</flux:callout.link> to see the location and full details.
                        @else
                            {{ \App\Enums\MembershipMode::chargesDues()
                                ? 'The location and full details are shown to members.'
                                : 'Verify your email address to see the location and full details.' }}
                        @endguest
                    </flux:callout.text>
                </flux:callout>
            @endif

            @if ($detailsVisible)
                <livewire:poll-box :subject="$event" />
                <livewire:help-wanted :event="$event" />
            @endif

            <x-event-resources :event="$event" />
        </article>

        <aside class="space-y-4 lg:row-span-2">
            <flux:card class="space-y-3">
                <div>
                    <flux:subheading>When</flux:subheading>
                    <flux:text class="font-medium">
                        {{ $times->day() }}<br>
                        {{ $times->hours() }}
                    </flux:text>
                    @if ($communityStart = $times->communityStart())
                        <flux:text size="sm">Community time: {{ $communityStart }}</flux:text>
                    @endif
                    @if ($event->isExpected())
                        <flux:button :href="route('events.calendar', $event)" icon="calendar-days" class="mt-3 w-full">Add to calendar</flux:button>
                    @endif
                </div>

                @if ($event->location)
                    <div>
                        <flux:subheading>Where</flux:subheading>
                        @if ($event->locationVisibleTo(auth()->user()))
                            @if ($event->location->is_public)
                                <flux:link :href="route('locations.show', $event->location)" wire:navigate class="block font-medium">{{ $event->location->name }}</flux:link>
                            @else
                                <flux:text class="font-medium">{{ $event->location->name }}</flux:text>
                            @endif
                            @if ($mapUrl = $event->location->mapUrl())
                                <flux:link :href="$mapUrl" external class="text-sm">{{ $event->location->address }}</flux:link>
                            @endif
                        @elseif (auth()->guest())
                            <flux:link :href="route('sign-in', ['next' => route('events.show', $event, absolute: false)])" class="text-sm">Sign in to see the location</flux:link>
                        @else
                            <flux:text>{{ $event->members_only ? 'Shown to members' : 'Shown to members and people with a seat' }}</flux:text>
                        @endif
                    </div>
                @endif

                @if ($event->presenter && $detailsVisible)
                    <div>
                        <flux:subheading>Presented by</flux:subheading>
                        <flux:text class="font-medium"><x-person-name :person="$event->presenter" /></flux:text>
                    </div>
                @endif

                @if (\App\Enums\Feature::Groups->enabled() && $event->group && $detailsVisible && auth()->user()?->canTakePart())
                    <div>
                        <flux:subheading>Group</flux:subheading>
                        <flux:link :href="route('groups.show', $event->group)" wire:navigate>{{ $event->group->name }}</flux:link>
                    </div>
                @endif

                <div>
                    <flux:subheading>Cost</flux:subheading>
                    <flux:text class="font-medium">{{ $event->priceLabel() }}</flux:text>
                </div>

                @if ($event->stream_url && $detailsVisible)
                    <flux:button :href="$event->stream_url" target="_blank" icon="play" class="w-full">Watch the live stream</flux:button>
                @endif
            </flux:card>

            @unless ($event->isCancelled())
                <livewire:event-registration :event="$event" />
            @endunless
        </aside>

        @if (\App\Enums\Feature::Conversations->enabled())
            <div class="lg:col-span-2">
                <livewire:conversation-thread :subject="$event" />
            </div>
        @endif
    </div>
</x-layouts.public>
