<div>
    @if ($poll)
        <flux:card id="poll" class="scroll-mt-24 space-y-4">
            <flux:heading size="lg" level="2">{{ $poll->question }}</flux:heading>

            @if (! $mayAnswer)
                <flux:text>
                    @guest
                        <flux:link :href="route('sign-in', ['next' => str($subject->conversationUrl())->after(url('')).'#poll'])">Sign in</flux:link> to answer.
                    @else
                        This poll is for members.
                    @endguest
                </flux:text>
            @endif

            @if ($isAnswering)
                <form wire:submit="vote" class="space-y-4">
                    @if ($poll->is_multiple)
                        <flux:checkbox.group wire:model="picks" label="Pick all that suit you">
                            @foreach ($poll->answers as $answer)
                                <flux:checkbox :value="$answer->id" :label="$answer->label" />
                            @endforeach
                        </flux:checkbox.group>
                    @else
                        <flux:radio.group wire:model="pick" aria-label="{{ $poll->question }}">
                            @foreach ($poll->answers as $answer)
                                <flux:radio :value="$answer->id" :label="$answer->label" />
                            @endforeach
                        </flux:radio.group>
                    @endif
                    <flux:error name="pick" />
                    <div class="flex flex-wrap items-center gap-3">
                        <flux:button type="submit" variant="primary" size="sm">{{ $mine ? 'Change my answer' : 'Answer' }}</flux:button>
                        <flux:text size="sm">{{ $showsNames ? 'Members can see what you picked.' : 'Nobody sees what you picked.' }}</flux:text>
                    </div>
                </form>
            @endif

            @if ($results)
                <ul class="space-y-3">
                    @foreach ($results as $answer)
                        @php($share = $people ? round($answer->voters_count / $people * 100) : 0)
                        <li>
                            <div class="flex justify-between gap-3">
                                <span @class(['font-medium' => in_array($answer->id, $mine, true)])>{{ $answer->label }}@if (in_array($answer->id, $mine, true)) <span class="text-sm font-normal text-zinc-500">(you)</span>@endif</span>
                                <span class="shrink-0 text-zinc-500">{{ $answer->voters_count }}</span>
                            </div>
                            <div class="mt-1 h-2 rounded-full bg-zinc-200 dark:bg-zinc-700" aria-hidden="true"><div class="h-2 rounded-full bg-accent" style="width: {{ $share }}%"></div></div>
                            @if ($showsNames && $answer->voters->isNotEmpty())
                                <flux:text size="sm" class="mt-1">{{ $answer->voters->take(12)->pluck('name')->join(', ') }}@if ($answer->voters_count > 12) and {{ $answer->voters_count - 12 }} more @endif</flux:text>
                            @endif
                        </li>
                    @endforeach
                </ul>
            @endif

            @if ($mayAnswer)
                <div class="flex flex-wrap items-center gap-2">
                    <flux:text size="sm">
                        {{ $people }} {{ str('person')->plural($people) }} answered.
                        @if ($poll->isClosed())
                            Closed.
                        @elseif ($poll->closes_at)
                            Open until {{ $poll->closes_at->copy()->setTimezone(auth()->user()->displayTimezone())->format('F j, g:i A') }}.
                        @endif
                    </flux:text>
                    @if ($mine && ! $poll->isClosed() && ! $isAnswering)
                        <flux:button wire:click="change" size="xs" variant="ghost">Change my answer</flux:button>
                        <flux:button wire:click="withdraw" size="xs" variant="ghost">Take it back</flux:button>
                    @endif
                </div>
            @endif
        </flux:card>
    @endif
</div>
