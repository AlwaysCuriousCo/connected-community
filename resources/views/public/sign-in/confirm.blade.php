<x-layouts.public title="Sign in">
    <x-slot:head><meta name="referrer" content="no-referrer"></x-slot:head>

    <div class="mx-auto max-w-md space-y-4 py-12">
        @if ($works)
            <flux:heading size="xl" level="1">Sign in to {{ config('app.name') }}</flux:heading>
            <form method="POST" action="{{ route('sign-in.link.use', $token) }}">
                @csrf
                <flux:button type="submit" variant="primary" class="w-full" autofocus>Sign in</flux:button>
            </form>
        @else
            <flux:heading size="xl" level="1">This link no longer works</flux:heading>
            <flux:text>Each link works once, for {{ \App\Support\SignIn::LINK_MINUTES }} minutes.</flux:text>
            <flux:button variant="primary" :href="route('sign-in.link')">Email me a new one</flux:button>
        @endif
    </div>
</x-layouts.public>
