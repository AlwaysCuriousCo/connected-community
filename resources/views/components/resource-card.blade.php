@props(['resource', 'showEvent' => true, 'showConversation' => true])

<flux:card class="flex h-full flex-col gap-2">
    <div class="flex flex-wrap items-center gap-2">
        <flux:badge size="sm">{{ $resource->category->getLabel() }}</flux:badge>
        @unless ($resource->is_public)
            <flux:badge size="sm" color="amber">{{ $resource->group?->is_private ? $resource->group->name : 'Members' }}</flux:badge>
        @endunless
    </div>

    <flux:heading size="lg">
        <a href="{{ $resource->openUrl() }}" target="_blank" rel="noopener" class="underline decoration-zinc-300 underline-offset-4 hover:decoration-accent">
            {{ $resource->title }}<span class="sr-only"> (opens in a new tab)</span>
        </a>
    </flux:heading>

    <flux:text size="sm">{{ $resource->sourceLabel() }}</flux:text>

    @if ($resource->description)
        <flux:text>{{ $resource->description }}</flux:text>
    @endif

    @if ($showEvent && $resource->event?->published_at?->isPast())
        <flux:text size="sm" class="mt-auto pt-2">
            From <flux:link :href="route('events.show', $resource->event)" wire:navigate>{{ $resource->event->title }}</flux:link>
        </flux:text>
    @endif

    @if ($showConversation && $resource->isApproved() && \App\Enums\Feature::Conversations->enabled())
        <flux:link :href="route('resources.show', $resource)" wire:navigate class="text-sm">Talk about it</flux:link>
    @endif
</flux:card>
