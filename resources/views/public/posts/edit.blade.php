@php($isExchange ??= $post?->type->is_exchange ?? false)
<x-layouts.public :title="$post ? 'Edit post' : 'New post'">
    <div class="max-w-2xl space-y-6 py-8">
        <flux:heading size="xl" level="1">{{ $post ? 'Edit your post' : ($isExchange ? 'Offer or ask' : 'Show, tell or ask') }}</flux:heading>
        @unless ($post)
            <flux:text>Members can see this and answer. {{ \App\Enums\Feature::LivingHome->enabled() && ! $isExchange ? 'Nobody else does, unless you choose that below.' : 'It is not shown to anyone else.' }}</flux:text>
        @endunless
        <livewire:post-editor :post="$post" :is-exchange="$isExchange" />
    </div>
</x-layouts.public>
