@props(['post'])

{{-- Eager load type, terms, author.media, media, and conversation with its comments count. --}}
@php($photo = $post->getFirstMedia('photos'))
@php($answers = $post->conversation?->comments_count ?? 0)

<a href="{{ $post->url() }}" wire:navigate class="block">
    <flux:card class="h-full space-y-3 transition hover:border-accent">
        @if ($photo)
            <x-cover :url="route('posts.photo', [$post, $photo->id, 'small' => 1])" />
        @endif

        <div class="flex flex-wrap items-center gap-2">
            <flux:badge size="sm">{{ $post->type->name }}</flux:badge>
            @foreach ($post->terms as $term)
                <flux:badge size="sm" color="blue">{{ $term->name }}</flux:badge>
            @endforeach
            @if ($post->solved_at)
                <flux:badge size="sm" color="green">{{ $post->type->is_exchange ? ($post->type->done_label ?: 'Taken') : 'Solved' }}</flux:badge>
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
