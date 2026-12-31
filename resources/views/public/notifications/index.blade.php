<x-layouts.public title="Notifications">
    <div class="max-w-3xl space-y-6 py-8">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <flux:heading size="xl" level="1">Notifications</flux:heading>
            <div class="flex gap-2">
                @if ($hasUnread)
                    <form method="POST" action="{{ route('notifications.read') }}">
                        @csrf
                        <flux:button type="submit" size="sm" variant="ghost">Mark all as read</flux:button>
                    </form>
                @endif
                <flux:button size="sm" icon="cog-6-tooth" :href="auth()->user()->notificationChoicesUrl()">Choose what you hear about</flux:button>
            </div>
        </div>

        @if (\App\Enums\Feature::PhoneNotifications->enabled() && ! \App\Support\Impersonation::isActive())
            <x-push-switch />
        @endif

        @forelse ($notifications as $notification)
            <a href="{{ route('notifications.open', $notification->id) }}" class="block">
                <flux:card class="space-y-1 transition hover:border-accent {{ $notification->unread() ? 'border-s-4 border-s-accent' : '' }}">
                    {{-- Titles and extracts are stored escaped, the way Filament's bell expects them. --}}
                    <flux:heading>{!! $notification->data['title'] ?? '' !!}@if ($notification->unread())<span class="sr-only"> (unread)</span>@endif</flux:heading>
                    @if (filled($notification->data['body'] ?? null))
                        <flux:text>{!! $notification->data['body'] !!}</flux:text>
                    @endif
                    <flux:text size="sm">{{ $notification->created_at->diffForHumans() }}</flux:text>
                </flux:card>
            </a>
        @empty
            <flux:text>Nothing yet. News and replies to you will show up here.</flux:text>
        @endforelse

        {{ $notifications->links() }}
    </div>
</x-layouts.public>
