<x-layouts.public title="Stop these emails">
    <div class="max-w-xl space-y-4 py-8">
        @if ($done)
            <flux:heading size="xl" level="1">Done</flux:heading>
            <flux:text>We won't email you about "{{ $topic->getLabel() }}" any more.</flux:text>
        @else
            <flux:heading size="xl" level="1">Stop these emails?</flux:heading>
            <flux:text>You won't get emails about "{{ $topic->getLabel() }}". You can still read everything on the site.</flux:text>
            <form method="POST" action="{{ $user->unsubscribeUrl($topic) }}">
                @csrf
                <flux:button type="submit" variant="primary">Stop these emails</flux:button>
            </form>
        @endif
        <flux:link :href="$user->notificationChoicesUrl()">See all your email choices</flux:link>
    </div>
</x-layouts.public>
