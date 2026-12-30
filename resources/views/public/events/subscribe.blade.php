@php($webcal = preg_replace('~^https?://~', 'webcal://', $url))

<x-layouts.public title="Subscribe to the calendar">
    <div class="max-w-2xl space-y-6 py-8">
        <div class="space-y-2">
            <flux:heading size="xl" level="1">Every event in your own calendar</flux:heading>
            <flux:text>Subscribe once. New events, changes and cancellations then show up by themselves. Some calendars take up to a day to notice a change.</flux:text>
        </div>

        @if (session('replaced'))
            <flux:callout variant="success" icon="check-circle" heading="You have a new address. Subscribe again with it, because the old one has stopped working." />
        @endif

        <div class="flex flex-wrap gap-3">
            <flux:button variant="primary" icon="calendar-days" :href="$webcal">Open in my calendar app</flux:button>
            <flux:button :href="'https://calendar.google.com/calendar/r?'.http_build_query(['cid' => $webcal])" target="_blank">Add to Google Calendar</flux:button>
        </div>

        <flux:card class="space-y-4">
            <flux:input label="Or copy the address" description="In Outlook, choose Add calendar, then Subscribe from web, and paste it." :value="$url" readonly copyable />
            <flux:text size="sm">This address is yours alone. Anyone who has it can see the events you can, including members-only details.</flux:text>
            <form method="POST" action="{{ route('events.subscribe') }}">
                @csrf
                <flux:button type="submit" size="sm" variant="ghost">Replace it with a new one</flux:button>
            </form>
        </flux:card>
    </div>
</x-layouts.public>
