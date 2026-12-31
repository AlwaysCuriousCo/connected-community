<x-layouts.public title="Groups">
    <div class="py-8">
        <div class="space-y-1">
            <flux:heading size="xl" level="1">Groups</flux:heading>
            <flux:text>People working on the same thing.</flux:text>
        </div>

        @if ($groups->isEmpty())
            <flux:text class="mt-6">There are no groups yet. Tell an organizer if you would like to start one.</flux:text>
        @endif

        <ul class="mt-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            @foreach ($groups as $group)
                <li>
                    <a href="{{ route('groups.show', $group) }}" wire:navigate class="block h-full">
                        <flux:card class="h-full space-y-3 transition hover:border-accent">
                            @if ($cover = $group->coverUrl('card'))
                                <img src="{{ $cover }}" alt="" loading="lazy" class="aspect-video w-full rounded-md object-cover">
                            @endif
                            <div class="flex flex-wrap items-center gap-2">
                                <flux:heading size="lg" level="2">{{ $group->name }}</flux:heading>
                                @if ($group->is_mine)
                                    <flux:badge size="sm" color="green">You're in it</flux:badge>
                                @elseif ($group->is_private)
                                    <flux:badge size="sm" icon="lock-closed">Private</flux:badge>
                                @endif
                            </div>
                            @if ($group->description)
                                <flux:text class="line-clamp-3">{{ $group->description }}</flux:text>
                            @endif
                            <flux:text size="sm">{{ $group->members_count }} {{ str('person')->plural($group->members_count) }}</flux:text>
                        </flux:card>
                    </a>
                </li>
            @endforeach
        </ul>
    </div>
</x-layouts.public>
