@php($filters = array_filter(['type' => $current?->id, 'open' => $onlyOpen ? 1 : null]))

<x-layouts.public title="Posts">
    <div class="py-8">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div class="space-y-1">
                <flux:heading size="xl" level="1">Show, tell and ask</flux:heading>
                <flux:text>What members make, learn and wonder about.</flux:text>
            </div>
            <flux:button variant="primary" icon="plus" :href="route('posts.create', array_filter(['type' => $current?->id]))" wire:navigate>New post</flux:button>
        </div>

        <nav aria-label="Kind of post" class="mt-4 flex flex-wrap gap-2">
            <flux:button size="sm" :variant="$filters ? 'ghost' : 'primary'" :href="route('posts.index')" wire:navigate>All</flux:button>
            @foreach ($types as $type)
                <flux:button size="sm" :variant="$type->is($current) ? 'primary' : 'ghost'" :href="route('posts.index', ['type' => $type->id])" wire:navigate>{{ $type->name }}</flux:button>
            @endforeach
            <flux:button size="sm" :variant="$onlyOpen ? 'primary' : 'ghost'" :href="route('posts.index', ['open' => 1])" wire:navigate>Needs an answer</flux:button>
        </nav>

        @if ($posts->isEmpty())
            <flux:text class="mt-6">{{ $onlyOpen ? 'Every question has an answer.' : 'Nothing here yet. Be the first.' }}</flux:text>
        @endif

        <div class="mt-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            @foreach ($posts as $post)
                <x-post-card :$post />
            @endforeach
        </div>

        <div class="mt-6">{{ $posts->links() }}</div>
    </div>
</x-layouts.public>
