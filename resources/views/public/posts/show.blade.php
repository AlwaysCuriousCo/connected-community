@php($isPublic = $post->isOpenToEveryone())
<x-layouts.public :title="$post->title">
    @if ($isPublic)
        <x-slot:head>
            <x-share-meta :title="$post->title" :url="$post->url()" :body="e($post->body)" :image="($photo = $post->getFirstMedia('photos')) ? route('posts.photo', [$post, $photo->id]) : null" />
        </x-slot:head>
    @endif

    <div class="max-w-3xl space-y-6 py-8">
        @if ($isMember)
            <div><flux:link :href="route($post->type->is_exchange ? 'exchange.index' : 'posts.index')" wire:navigate class="text-sm">{{ $post->type->is_exchange ? 'Exchange board' : 'All posts' }}</flux:link></div>
        @endif

        <div class="space-y-3">
            <div class="flex flex-wrap gap-2">
                <flux:badge>{{ $post->type->name }}</flux:badge>
                @foreach ($post->terms as $term)
                    <flux:badge color="blue">{{ $term->name }}</flux:badge>
                @endforeach
                @if ($isPublic && $isMember)
                    <flux:badge icon="globe-alt">Everyone can see this</flux:badge>
                @endif
            </div>
            <flux:heading size="xl" level="1">{{ $post->title }}</flux:heading>
            <div class="flex items-center gap-3">
                <flux:avatar size="sm" circle :name="$post->author->name ?? '?'" :src="$isMember ? $post->author?->getFilamentAvatarUrl() : null" />
                <div>
                    <span class="font-medium">{{ $post->author->name ?? 'A former member' }}</span>
                    <flux:text size="sm">{{ $post->created_at->diffForHumans() }}@if ($post->edited_at) · edited @endif</flux:text>
                </div>
            </div>
            @if ($isMember)
                <livewire:post-actions :$post />
            @endif
            @if ($mayWriteTo)
                <flux:button :href="route('messages.create', $post->author)" icon="envelope" size="sm">Write to {{ $post->author->name }}</flux:button>
            @endif
            @if ($asked)
                <flux:text size="sm">We asked {{ $asked }} {{ str('member')->plural($asked) }} who may know. If nobody answers within a day, we ask a few more.</flux:text>
            @endif
        </div>

        <div class="break-words leading-relaxed">{{ $post->html() }}</div>

        @if ($post->media->isNotEmpty())
            <div @class(['grid gap-3', 'sm:grid-cols-2' => $post->media->count() > 1])>
                @foreach ($post->media as $photo)
                    <a href="{{ route('posts.photo', [$post, $photo->id]) }}" target="_blank"><img src="{{ route('posts.photo', [$post, $photo->id]) }}" alt="Photo {{ $loop->iteration }} of {{ $post->title }}" loading="lazy" class="w-full rounded-lg"></a>
                @endforeach
            </div>
        @endif

        @if ($isMember)
            <livewire:poll-box :subject="$post" />
        @endif

        <livewire:conversation-thread :subject="$post" />
    </div>
</x-layouts.public>
