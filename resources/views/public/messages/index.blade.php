<x-layouts.public title="Messages">
    <div class="max-w-3xl space-y-6 py-8">
        <div class="space-y-2">
            <flux:heading size="xl" level="1">Messages</flux:heading>
            <flux:text>Private messages between you and other members. Nobody sees your email address.</flux:text>
        </div>

        @forelse ($conversations as $private)
            @php($other = $private->otherThan(auth()->user()))
            @php($last = $private->conversation->comments->first())
            <a href="{{ route('messages.show', $private) }}" class="block" wire:navigate>
                <flux:card class="flex gap-3 transition hover:border-accent">
                    <flux:avatar circle :name="$other->name ?? '?'" :src="$other?->getFilamentAvatarUrl()" />
                    <div class="min-w-0 flex-1">
                        <div class="flex items-baseline justify-between gap-3">
                            <span class="truncate font-medium">{{ $other->name ?? 'A former member' }}</span>
                            @if ($last)
                                <flux:text size="sm" class="shrink-0">{{ $last->created_at->diffForHumans() }}</flux:text>
                            @endif
                        </div>
                        @if ($last)
                            <flux:text class="truncate">{{ $last->isBy(auth()->user()) ? 'You: ' : '' }}{{ $last->body ?: 'A photo' }}</flux:text>
                        @endif
                    </div>
                </flux:card>
            </a>
        @empty
            <flux:text>
                No messages yet.
                @if (\App\Enums\Feature::Directory->enabled())
                    Find someone in the <flux:link :href="\App\Filament\Member\Resources\Directory\DirectoryResource::getUrl(panel: 'member')">member directory</flux:link> and write to them.
                @endif
            </flux:text>
        @endforelse

        {{ $conversations->links() }}

        @if ($blocked->isNotEmpty())
            <div class="space-y-3 border-t border-zinc-200 pt-6 dark:border-zinc-700">
                <flux:heading level="2">People you blocked</flux:heading>
                @foreach ($blocked as $person)
                    <form method="POST" action="{{ route('messages.unblock', $person) }}" class="flex items-center justify-between gap-3">
                        @csrf
                        <span>{{ $person->name }}</span>
                        <flux:button type="submit" size="sm" :aria-label="'Unblock '.$person->name">Unblock</flux:button>
                    </form>
                @endforeach
            </div>
        @endif
    </div>
</x-layouts.public>
