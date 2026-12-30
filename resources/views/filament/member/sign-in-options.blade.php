{{-- Under the member panel's sign-in and registration forms. --}}
<div class="fi-sign-in-options" style="display: grid; gap: 0.75rem; margin-top: 1.5rem;">
    @if (\App\Support\GoogleSignIn::isConfigured())
        <x-filament::button tag="a" :href="route('sign-in.google')" color="gray" outlined>Continue with Google</x-filament::button>
    @endif
    @if ($signIn)
        <x-filament::button tag="a" :href="route('sign-in.link')" color="gray" outlined icon="heroicon-o-envelope">Email me a sign-in link</x-filament::button>
    @endif
</div>
