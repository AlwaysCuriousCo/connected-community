@php($rsvp = $event->isDropIn() && \App\Enums\Feature::Attendees->enabled() && $event->starts_at->isFuture())

<flux:card class="space-y-3">
    <flux:heading>{{ $rsvp ? 'Are you coming?' : 'Registration' }}</flux:heading>

    @if ($event->capacity !== null)
        <flux:text>{{ $seatsRemaining }} of {{ $event->capacity }} seats left</flux:text>
    @endif

    @if ($rsvp)
        <flux:text>No registration needed, just come along. Tell us if you plan to, and we'll remind you the day before.</flux:text>
        @guest
            <flux:button variant="primary" :href="route('sign-in', ['next' => route('events.show', $event, absolute: false)])" class="w-full">Sign in to answer</flux:button>
        @elseif ($event->detailsVisibleTo(auth()->user()))
            @php($answer = $this->registration?->state)
            <div class="grid grid-cols-2 gap-2">
                <flux:button wire:click="rsvp(false)" :variant="$answer?->holdsSeat() ? 'primary' : 'outline'" :aria-pressed="$answer?->holdsSeat() ? 'true' : 'false'">Going</flux:button>
                <flux:button wire:click="rsvp(true)" :variant="$answer?->equals(\App\States\Registration\Maybe::class) ? 'primary' : 'outline'" :aria-pressed="$answer?->equals(\App\States\Registration\Maybe::class) ? 'true' : 'false'">Maybe</flux:button>
            </div>
            @if ($answer?->wantsReminder())
                <flux:button wire:click="cancel" variant="ghost" size="sm" class="w-full">I can't make it</flux:button>
            @endif
        @endguest
    @elseif ($this->registration?->state->holdsSeat())
        <flux:callout variant="success" icon="check-circle" heading="You're registered." text="We'll email you a reminder the day before." />
        @if ($event->price_cents > 0 && ! $this->registration->paid_at)
            <flux:text size="sm">Payment of {{ $event->priceLabel() }} is due before the event.</flux:text>
        @endif
        <flux:button wire:click="cancel" wire:confirm="Cancel your registration?" variant="ghost" class="w-full">Cancel registration</flux:button>
    @elseif ($this->registration?->state->equals(\App\States\Registration\Waitlisted::class))
        <flux:callout icon="clock" heading="You're on the waitlist." text="We'll move you up automatically and email you if a seat opens." />
        <flux:button wire:click="cancel" variant="ghost" class="w-full">Leave the waitlist</flux:button>
    @elseif (! $event->registration_open)
        <flux:text>{{ $event->isDropIn() ? 'No registration needed — just come along.' : 'Registration is closed.' }}</flux:text>
    @elseif (auth()->guest())
        <flux:button variant="primary" wire:click="signIn" class="w-full">Sign in to register</flux:button>
        <flux:button wire:click="signIn(true)" class="w-full">Create an account</flux:button>
        <flux:text size="sm">We'll bring you back here and finish registering you.</flux:text>
    @elseif ($ineligibilityReason)
        <flux:callout variant="warning" icon="exclamation-triangle" :text="$ineligibilityReason" />
    @else
        <flux:button variant="primary" wire:click="register" class="w-full">
            {{ $event->hasSeatAvailable() ? 'Register' : 'Join the waitlist' }}
        </flux:button>
    @endif

    @if ($attendees && $attendees->going + $attendees->maybe > 0)
        <div class="space-y-2 border-t border-zinc-200 pt-3 dark:border-zinc-700">
            <flux:subheading>{{ $event->starts_at->isFuture() ? "Who's going" : 'Who came' }}</flux:subheading>
            <ul class="flex flex-wrap gap-x-4 gap-y-2">
                @foreach ($attendees->people as $person)
                    <li class="flex items-center gap-2 text-sm">
                        <flux:avatar size="xs" circle :name="$person->name" :src="$person->getFilamentAvatarUrl()" />
                        {{ $person->name }}
                    </li>
                @endforeach
            </ul>
            @if ($others = $attendees->others())
                <flux:text size="sm">{{ $others }}</flux:text>
            @endif
            @if ($attendees->maybe)
                <flux:text size="sm">{{ $attendees->maybe }} might come</flux:text>
            @endif
        </div>
    @endif

    @error('registration')
        <flux:callout variant="danger" icon="x-circle" :text="$message" />
    @enderror
</flux:card>
