<flux:card class="space-y-4">
    <flux:heading size="lg" level="2">{{ $count }} {{ str('person')->plural($count) }}</flux:heading>

    @if ($hasAsked)
        <flux:callout icon="clock" heading="You asked to join" text="You get an email when somebody lets you in." />
        <flux:button wire:click="leave" size="sm" variant="ghost">Take it back</flux:button>
    @elseif (! $isMember)
        <flux:button wire:click="join" variant="primary" class="w-full">{{ $group->is_private ? 'Ask to join' : 'Join' }}</flux:button>
        <flux:text size="sm">The people in it see your name, and you hear when somebody writes.</flux:text>
    @endif

    @if ($requests->isNotEmpty())
        <div class="space-y-2">
            <flux:subheading>Asked to join</flux:subheading>
            <ul class="space-y-2">
                @foreach ($requests as $person)
                    <li wire:key="request-{{ $person->id }}" class="flex flex-wrap items-center gap-2">
                        <flux:avatar size="xs" circle :name="$person->name" :src="$person->getFilamentAvatarUrl()" />
                        <span class="me-auto">{{ $person->name }}</span>
                        <flux:button wire:click="admit({{ $person->id }})" size="xs" variant="primary" aria-label="Let {{ $person->name }} in">Let in</flux:button>
                        <flux:button wire:click="remove({{ $person->id }})" wire:confirm="Turn {{ $person->name }} down? They are not told." size="xs" variant="ghost" aria-label="Turn {{ $person->name }} down">No</flux:button>
                    </li>
                @endforeach
            </ul>
        </div>
    @endif

    @if ($people->isNotEmpty())
        <ul class="space-y-2">
            @foreach ($people as $person)
                @php($profileUrl = $person->profileUrl(auth()->user()))
                <li wire:key="person-{{ $person->id }}" class="flex items-center gap-2">
                    <flux:avatar size="xs" circle :name="$person->name" :src="$person->getFilamentAvatarUrl()" />
                    @if ($profileUrl)
                        <flux:link :href="$profileUrl" variant="ghost">{{ $person->name }}</flux:link>
                    @else
                        <span>{{ $person->name }}</span>
                    @endif
                    @if ($person->pivot->is_leader)
                        <flux:badge size="sm">Leads</flux:badge>
                    @elseif ($isLeader && ! $person->is(auth()->user()))
                        <flux:button wire:click="remove({{ $person->id }})" wire:confirm="Take {{ $person->name }} out of this group? They are not told." size="xs" variant="ghost" icon="x-mark" class="ms-auto" aria-label="Take {{ $person->name }} out" />
                    @endif
                </li>
            @endforeach
        </ul>
        @if ($count > $people->count())
            <flux:text size="sm">and {{ $count - $people->count() }} more</flux:text>
        @endif
    @endif

    @if ($isMember)
        <flux:button wire:click="leave" wire:confirm="Leave this group?{{ $group->is_private ? ' Somebody has to let you in again if you change your mind.' : '' }}" size="sm" variant="ghost">Leave the group</flux:button>
    @endif
</flux:card>
