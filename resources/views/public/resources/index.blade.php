<x-layouts.public title="Resources">
    <div class="py-8">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div class="space-y-1">
                <flux:heading size="xl" level="1">Resources</flux:heading>
                <flux:text>Meeting slides, reference documents and useful links.</flux:text>
            </div>

            @auth
                <flux:button icon="arrow-up-tray" :href="route('filament.member.resources.shared-files.create')">Share a file or link</flux:button>
            @endauth
        </div>

        <div class="mt-4 flex flex-wrap gap-2">
            <flux:button size="sm" :variant="$category ? 'ghost' : 'primary'" :href="route('resources.index')" wire:navigate>All</flux:button>
            @foreach ($categories as $option)
                <flux:button size="sm" :variant="$category === $option ? 'primary' : 'ghost'" :href="route('resources.index', ['category' => $option->value])" wire:navigate>
                    {{ $option->getLabel() }}
                </flux:button>
            @endforeach
        </div>

        @if ($hasHidden)
            <flux:callout icon="lock-closed" class="mt-6">
                <flux:callout.text>
                    Some resources are for members only.
                    @guest
                        <flux:callout.link :href="route('sign-in', ['next' => request()->getRequestUri()])">Sign in to see them</flux:callout.link>
                    @endguest
                </flux:callout.text>
            </flux:callout>
        @endif

        <div class="mt-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            @forelse ($resources as $resource)
                <x-resource-card :resource="$resource" />
            @empty
                <flux:text>{{ $category ? 'Nothing in this category yet.' : 'Nothing here yet.' }}</flux:text>
            @endforelse
        </div>

        <div class="mt-6">{{ $resources->links() }}</div>
    </div>
</x-layouts.public>
