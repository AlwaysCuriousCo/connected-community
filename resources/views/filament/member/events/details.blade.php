@php
    use App\Enums\MembershipMode;
    use App\Filament\Member\Resources\Events\EventResource;
    use App\States\Registration\Maybe;
    use App\States\Registration\Waitlisted;
    use App\Support\EventTimes;

    $user = auth()->user();
    $detailsVisible = $event->detailsVisibleTo($user);
    $times = EventTimes::for($event, $user);
    $status = EventResource::statusFor($event);
    $unpaid = $status?->holdsSeat() && $event->price_cents > 0 && ! EventResource::registrationFor($event)->paid_at;
    $reason = $event->isDropIn() ? null : $event->ineligibilityReason($user);
@endphp

<div class="space-y-5 text-sm text-gray-700 dark:text-gray-300">
    @if ($event->isCancelled())
        <p class="rounded-lg bg-danger-50 p-3 text-danger-700 dark:bg-danger-400/10 dark:text-danger-400">
            <strong>This event is cancelled.</strong>
            {{ $detailsVisible ? $event->cancellation_note : '' }}
        </p>
    @elseif ($status)
        <p @class([
            'rounded-lg p-3',
            'bg-success-50 text-success-700 dark:bg-success-400/10 dark:text-success-400' => $status->holdsSeat(),
            'bg-warning-50 text-warning-700 dark:bg-warning-400/10 dark:text-warning-400' => ! $status->holdsSeat(),
        ])>
            @if ($status->equals(Waitlisted::class))
                <strong>You're on the waitlist.</strong> We'll move you up automatically and email you if a seat opens.
            @elseif ($status->equals(Maybe::class))
                <strong>You might come.</strong> We'll remind you the day before.
            @else
                <strong>{{ $event->isDropIn() ? "You're going." : "You're registered." }}</strong>
                {{ $unpaid ? "Payment of {$event->priceLabel()} is due before the event." : '' }}
            @endif
        </p>
    @elseif ($reason)
        <p class="rounded-lg bg-gray-100 p-3 dark:bg-white/5">{{ $reason }}</p>
    @endif

    @if ($detailsVisible && $cover = $event->coverUrl('card'))
        <img src="{{ $cover }}" alt="" class="aspect-video w-full rounded-lg bg-gray-100 object-cover dark:bg-gray-800">
    @endif

    <dl class="grid gap-4 sm:grid-cols-2">
        <div>
            <dt class="text-gray-500 dark:text-gray-400">When</dt>
            <dd class="font-medium text-gray-950 dark:text-white">{{ $times->day() }}<br>{{ $times->hours() }}</dd>
            @if ($communityStart = $times->communityStart())
                <dd>Community time: {{ $communityStart }}</dd>
            @endif
            @if ($event->isExpected())
                <dd><x-filament::link :href="route('events.calendar', $event)">Add to calendar</x-filament::link></dd>
            @endif
        </div>

        @if ($event->location)
            <div>
                <dt class="text-gray-500 dark:text-gray-400">Where</dt>
                @if ($event->locationVisibleTo($user))
                    <dd class="font-medium text-gray-950 dark:text-white">{{ $event->location->name }}</dd>
                    @if ($mapUrl = $event->location->mapUrl())
                        <dd><x-filament::link :href="$mapUrl" target="_blank">{{ $event->location->address }}</x-filament::link></dd>
                    @endif
                @else
                    <dd>{{ $event->members_only ? 'Shown to members' : 'Shown to members and people with a seat' }}</dd>
                @endif
            </div>
        @endif

        <div>
            <dt class="text-gray-500 dark:text-gray-400">Cost</dt>
            <dd class="font-medium text-gray-950 dark:text-white">{{ $event->priceLabel() }}</dd>
        </div>

        @if ($event->isDropIn())
            <div>
                <dt class="text-gray-500 dark:text-gray-400">Registration</dt>
                <dd class="font-medium text-gray-950 dark:text-white">Not needed, just come along</dd>
            </div>
        @elseif ($event->capacity !== null)
            <div>
                <dt class="text-gray-500 dark:text-gray-400">Seats</dt>
                <dd class="font-medium text-gray-950 dark:text-white">{{ max(0, $event->capacity - $event->seats_taken_count) }} of {{ $event->capacity }} left</dd>
            </div>
        @endif

        @if ($event->presenter && $detailsVisible)
            <div>
                <dt class="text-gray-500 dark:text-gray-400">Presented by</dt>
                <dd class="font-medium text-gray-950 dark:text-white">{{ $event->presenter->name }}</dd>
            </div>
        @endif
    </dl>

    @if ($detailsVisible)
        @if ($event->summary)
            <p class="text-base text-gray-950 dark:text-white">{{ $event->summary }}</p>
        @endif

        @if (filled($event->body))
            <div class="prose prose-sm max-w-none dark:prose-invert">{!! str($event->body)->sanitizeHtml() !!}</div>
        @endif

        @if ($event->stream_url)
            <x-filament::button tag="a" :href="$event->stream_url" target="_blank" icon="heroicon-o-play" color="gray">Watch the live stream</x-filament::button>
        @endif
    @elseif (! $reason)
        <p>{{ MembershipMode::chargesDues() ? 'The location and full details are shown to members.' : 'Verify your email address to see the location and full details.' }}</p>
    @endif
</div>
