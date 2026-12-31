@php($name = $other->name ?? 'A former member')
<x-layouts.public :title="$name">
    <div class="max-w-3xl space-y-6 py-8">
        <div><flux:link :href="route('messages.index')" wire:navigate class="text-sm">All messages</flux:link></div>

        <div class="flex flex-wrap items-center gap-3">
            <flux:avatar circle :name="$name" :src="$other?->getFilamentAvatarUrl()" />
            <flux:heading size="xl" level="1" class="flex-1"><x-person-name :person="$other" /></flux:heading>
            @if ($other)
                <form method="POST" action="{{ route($isBlocked ? 'messages.unblock' : 'messages.block', $other) }}">
                    @csrf
                    <flux:button type="submit" size="sm" variant="ghost" icon="no-symbol">{{ $isBlocked ? 'Unblock' : 'Block' }}</flux:button>
                </form>
            @endif
        </div>
        <flux:text size="sm">Only the two of you can read this. If you report a message, an organizer sees that one message.</flux:text>

        @if ($isBlocked)
            <flux:callout icon="no-symbol" :heading="'You blocked '.$name.'. Neither of you can write here.'" />
        @endif

        <livewire:conversation-thread :subject="$conversation" />
    </div>
</x-layouts.public>
