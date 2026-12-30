<div>
    @if ($jobs->isNotEmpty())
        <flux:card id="help" class="scroll-mt-24 space-y-4">
            <div>
                <flux:heading size="lg" level="2">Hands needed</flux:heading>
                <flux:text>
                    @if ($mayHelp)
                        Pick something and we'll remind you two days before.
                    @elseif (auth()->guest())
                        <flux:link :href="route('sign-in', ['next' => route('events.show', $event, absolute: false).'#help'])">Sign in</flux:link> to help.
                    @else
                        Members can sign up to help.
                    @endif
                </flux:text>
            </div>

            <ul class="divide-y divide-zinc-200 dark:divide-zinc-700">
                @foreach ($jobs as $slot)
                    @php($isMine = $slot->offers->contains('user_id', auth()->id()))
                    @php($open = max(0, $slot->needed - $slot->offers->count()))
                    <li wire:key="slot-{{ $slot->id }}" class="flex items-start justify-between gap-4 py-3 last:pb-0">
                        <div class="min-w-0">
                            <span class="font-medium">{{ $slot->title }}</span>
                            @if ($slot->note)
                                <flux:text>{{ $slot->note }}</flux:text>
                            @endif
                            @if ($mayHelp || $seesNames)
                                @if ($slot->offers->isNotEmpty())
                                    <flux:text size="sm">
                                        {{ ucfirst($slot->offers->sortBy(fn ($offer) => $offer->user->isNot(auth()->user()))->map(fn ($offer) => match (true) {
                                            $offer->user->is(auth()->user()) => 'You',
                                            $seesNames || $offer->user->isInDirectory() => $offer->user->name,
                                            default => 'a member',
                                        })->countBy()->map(fn ($count, $name) => $name === 'a member' && $count > 1 ? "{$count} members" : $name)->join(', ', ' and ')) }}
                                    </flux:text>
                                @endif
                            @endif
                            @if ($open && $slot->needed > 1)
                                <flux:text size="sm">{{ $open }} of {{ $slot->needed }} still needed</flux:text>
                            @endif
                        </div>
                        <div class="shrink-0">
                            @if ($isMine)
                                <flux:button wire:click="withdraw({{ $slot->id }})" wire:confirm="Are you sure? We'll let the organizers know." size="sm" variant="ghost" aria-label="I can't do it after all: {{ $slot->title }}">I can't after all</flux:button>
                            @elseif (! $open)
                                <flux:badge size="sm" color="green" icon="check">Taken care of</flux:badge>
                            @elseif ($mayHelp)
                                <flux:button wire:click="claim({{ $slot->id }})" size="sm" variant="primary" aria-label="I'll do it: {{ $slot->title }}">I'll do it</flux:button>
                            @endif
                        </div>
                    </li>
                @endforeach
            </ul>

            <flux:error name="help" />

            @if ($needsSeat)
                <flux:callout icon="ticket" text="Helping does not hold a seat for you. If you are coming to the event itself, please register too." />
            @endif
        </flux:card>
    @endif
</div>
