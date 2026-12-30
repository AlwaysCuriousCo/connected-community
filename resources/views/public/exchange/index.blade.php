<x-layouts.public title="Exchange board">
    <div class="py-8">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div class="space-y-1">
                <flux:heading size="xl" level="1">Exchange board</flux:heading>
                <flux:text>Tools, material and other things between members. You arrange it with each other, also the money.</flux:text>
            </div>
            <flux:button variant="primary" icon="plus" :href="route('exchange.create', array_filter(['type' => $current?->id]))" wire:navigate>Offer or ask</flux:button>
        </div>

        <nav aria-label="Kind" class="mt-4 flex flex-wrap gap-2">
            <flux:button size="sm" :variant="$current ? 'ghost' : 'primary'" :href="route('exchange.index')" wire:navigate>All</flux:button>
            @foreach ($types as $type)
                <flux:button size="sm" :variant="$type->is($current) ? 'primary' : 'ghost'" :href="route('exchange.index', ['type' => $type->id])" wire:navigate>{{ $type->name }}</flux:button>
            @endforeach
        </nav>

        @if ($ended->isNotEmpty())
            <flux:callout icon="clock" heading="No longer on the board" class="mt-6">
                <flux:callout.text>
                    Is it still available? Open it to put it up again:
                    @foreach ($ended as $post)
                        <flux:callout.link :href="$post->url()">{{ $post->title }}</flux:callout.link>@unless ($loop->last), @endunless
                    @endforeach
                </flux:callout.text>
            </flux:callout>
        @endif

        @if ($posts->isEmpty())
            <flux:text class="mt-6">Nothing here now. Is there something in your workshop that somebody else could use?</flux:text>
        @endif

        <div class="mt-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            @foreach ($posts as $post)
                <x-post-card :$post />
            @endforeach
        </div>

        <div class="mt-6">{{ $posts->links() }}</div>
    </div>
</x-layouts.public>
