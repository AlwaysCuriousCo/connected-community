<x-layouts.public :title="'Write to '.$person->name">
    <div class="max-w-3xl space-y-6 py-8">
        <div class="flex items-center gap-3">
            <flux:avatar circle :name="$person->name" :src="$person->getFilamentAvatarUrl()" />
            <flux:heading size="xl" level="1">Write to {{ $person->name }}</flux:heading>
        </div>

        @if ($takesMessages)
            <form method="POST" action="{{ route('messages.store', $person) }}" class="space-y-4">
                @csrf
                <flux:textarea name="body" label="Your message" description="They get it by email and can answer from there. Neither of you sees the other's address." rows="6" maxlength="{{ \App\Models\Comment::MAX_LENGTH }}" required>{{ old('body') }}</flux:textarea>
                <flux:button type="submit" variant="primary">Send</flux:button>
            </form>
        @else
            <flux:text>{{ $person->name }} is not taking messages.</flux:text>
        @endif
    </div>
</x-layouts.public>
