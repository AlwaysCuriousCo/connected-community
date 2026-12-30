<x-layouts.public :title="$post->title">
    <div class="max-w-3xl space-y-6 py-8">
        <div><flux:link :href="route('posts.index')" wire:navigate class="text-sm">All posts</flux:link></div>

        <div class="space-y-3">
            <div class="flex flex-wrap gap-2">
                <flux:badge>{{ $post->type->name }}</flux:badge>
                @foreach ($post->terms as $term)
                    <flux:badge color="blue">{{ $term->name }}</flux:badge>
                @endforeach
            </div>
            <flux:heading size="xl" level="1">{{ $post->title }}</flux:heading>
            <div class="flex items-center gap-3">
                <flux:avatar size="sm" circle :name="$post->author->name ?? '?'" :src="$post->author?->getFilamentAvatarUrl()" />
                <div>
                    <span class="font-medium">{{ $post->author->name ?? 'A former member' }}</span>
                    <flux:text size="sm">{{ $post->created_at->diffForHumans() }}@if ($post->edited_at) · edited @endif</flux:text>
                </div>
            </div>
            <livewire:post-actions :$post />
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

        <livewire:conversation-thread :subject="$post" />
    </div>
</x-layouts.public>
