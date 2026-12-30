@props(['post'])

{{-- Eager load type, author.media, media, and conversation with its comments count. --}}
@php($photo = $post->getFirstMedia('photos'))
@php($answers = $post->conversation?->comments_count ?? 0)

<a href="{{ $post->url() }}" wire:navigate class="block">
    <flux:card class="h-full space-y-3 transition hover:border-accent">
        @if ($photo)
            <x-cover :url="route('posts.photo', [$post, $photo->id, 'small' => 1])" />
        @endif

        <div class="flex flex-wrap items-center gap-2">
            <flux:badge size="sm">{{ $post->type->name }}</flux:badge>
            @if ($post->solved_at)
                <flux:badge size="sm" color="green">Solved</flux:badge>
            @endif
            @if ($post->isHidden())
                <flux:badge size="sm" color="amber">Not shown to members</flux:badge>
            @endif
        </div>

        <flux:heading size="lg">{{ $post->title }}</flux:heading>
        @unless ($photo)
            <flux:text class="line-clamp-4">{{ $post->body }}</flux:text>
        @endunless

        <flux:text size="sm">
            {{ $post->author->name ?? 'A former member' }} · {{ $post->created_at->diffForHumans() }}
            @if ($answers)
                · {{ $answers }} {{ str('comment')->plural($answers) }}
            @endif
        </flux:text>
    </flux:card>
</a>
