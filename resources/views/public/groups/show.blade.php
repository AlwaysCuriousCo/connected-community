<x-layouts.public :title="$group->name">
    <div class="grid gap-8 py-8 lg:grid-cols-3 lg:grid-rows-[auto_1fr]">
        <header class="space-y-4 lg:col-span-2">
            <flux:link :href="route('groups.index')" wire:navigate class="text-sm">All groups</flux:link>
            @if ($cover = $group->coverUrl())
                <img src="{{ $cover }}" alt="" class="aspect-[3/1] w-full rounded-lg object-cover">
            @endif
            <div class="flex flex-wrap items-center gap-3">
                <flux:heading size="xl" level="1">{{ $group->name }}</flux:heading>
                @if ($group->is_private)
                    <flux:badge size="sm" icon="lock-closed">Private</flux:badge>
                @endif
            </div>
            @if ($group->description)
                <flux:text class="whitespace-pre-line text-base">{{ $group->description }}</flux:text>
            @endif
            @if ($group->is_private)
                <flux:text size="sm">Only the people in it and community managers can read what is here.</flux:text>
            @endif
        </header>

        <aside class="lg:row-span-2">
            <livewire:group-people :$group />
        </aside>

        <div class="space-y-8 lg:col-span-2">

            @if ($events->isNotEmpty())
                <section class="space-y-3">
                    <flux:heading size="lg" level="2">Coming up</flux:heading>
                    <div class="grid gap-4 sm:grid-cols-2">
                        @foreach ($events as $event)
                            <x-event-card :$event />
                        @endforeach
                    </div>
                </section>
            @endif

            @if ($files->isNotEmpty() || $isMember)
                <section class="space-y-3">
                    <div class="flex items-center justify-between gap-4">
                        <flux:heading size="lg" level="2">Files and links</flux:heading>
                        @if ($isMember)
                            <flux:button :href="\App\Filament\Member\Resources\Library\SharedFileResource::getUrl('create', ['group' => $group->id], panel: 'member')" size="sm" icon="plus">Share something</flux:button>
                        @endif
                    </div>
                    @if ($files->isEmpty())
                        <flux:text>Plans, cut lists and links everyone in the group needs.</flux:text>
                    @endif
                    <div class="grid gap-4 sm:grid-cols-2">
                        @foreach ($files as $resource)
                            <x-resource-card :$resource />
                        @endforeach
                    </div>
                </section>
            @endif

            @if ($isOpen)
                <livewire:conversation-thread :subject="$group" />
            @endif
        </div>
    </div>
</x-layouts.public>
