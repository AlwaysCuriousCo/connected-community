<x-layouts.public title="Get a sign-in link">
    <div class="mx-auto max-w-md space-y-4 py-12">
        <flux:heading size="xl" level="1">Get a sign-in link</flux:heading>

        @if (session('sent'))
            <flux:callout variant="success" icon="envelope" heading="Check your email">
                <flux:callout.text>If {{ session('sent') }} has an account, a sign-in link is on its way. It works for {{ \App\Support\SignIn::LINK_MINUTES }} minutes.</flux:callout.text>
            </flux:callout>
            <flux:text>Nothing after a few minutes? Look in your spam folder, or <flux:link :href="route('join')">create an account</flux:link>.</flux:text>
        @else
            <flux:text>We'll email you a link that signs you in. No password needed.</flux:text>
            <form method="POST" action="{{ route('sign-in.link') }}" class="space-y-4">
                @csrf
                <flux:input name="email" type="email" label="Email address" :value="old('email')" autocomplete="email" required autofocus />
                <flux:button type="submit" variant="primary" class="w-full">Email me a link</flux:button>
            </form>
            <flux:link :href="route('filament.member.auth.login')">Use my password instead</flux:link>
        @endif
    </div>
</x-layouts.public>
