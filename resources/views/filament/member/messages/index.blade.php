@php($name = $other->name ?? 'A former member')
@php($isBlocked = $other !== null && $blocked->contains($other))
@php($hasPane = $open !== null || $person !== null)

<x-filament-panels::page>
    <div class="grid gap-6 lg:grid-cols-[20rem_minmax(0,1fr)] lg:items-start">
        {{-- Phones show the list or what is open, not both. --}}
        <nav aria-label="Conversations" @class(['space-y-4', 'max-lg:hidden' => $hasPane])>
            <x-filament::section compact>
                @if ($conversations->isEmpty())
                    <p class="text-sm text-gray-500 dark:text-gray-400">
                        No messages yet. When you write to another member, or they write to you, it shows here.
                    </p>
                @endif

                <ul class="-mx-2 space-y-1">
                    @foreach ($conversations as $private)
                        @php($with = $private->otherThan($user))
                        @php($last = $private->conversation->comments->first())
                        @php($count = $unread[$private->conversation->id] ?? 0)
                        <li wire:key="conversation-{{ $private->id }}">
                            <a
                                href="{{ static::getUrl(['conversation' => $private->id]) }}"
                                wire:click.prevent="open({{ $private->id }})"
                                @if ($open?->is($private)) aria-current="true" @endif
                                @class([
                                    'flex items-center gap-3 rounded-lg p-2 hover:bg-gray-100 dark:hover:bg-white/5',
                                    'bg-gray-100 dark:bg-white/5' => $open?->is($private),
                                ])
                            >
                                <x-member-avatar :member="$with ?? new \App\Models\User(['name' => '?'])" class="size-10 text-sm" />
                                <span class="min-w-0 flex-1">
                                    <span class="flex items-baseline justify-between gap-2">
                                        <span @class(['truncate text-sm text-gray-950 dark:text-white', $count ? 'font-semibold' : 'font-medium'])>{{ $with->name ?? 'A former member' }}</span>
                                        @if ($last)
                                            <span class="shrink-0 text-xs text-gray-500 dark:text-gray-400">{{ $last->created_at->diffForHumans(short: true) }}</span>
                                        @endif
                                    </span>
                                    <span class="flex items-center justify-between gap-2">
                                        <span @class(['truncate text-sm', $count ? 'font-medium text-gray-950 dark:text-white' : 'text-gray-500 dark:text-gray-400'])>
                                            @if ($last)
                                                {{ $last->isBy($user) ? 'You: ' : '' }}{{ $last->body ?: 'A photo' }}
                                            @endif
                                        </span>
                                        @if ($count)
                                            <x-filament::badge color="danger" size="sm" class="shrink-0">{{ $count }}<span class="sr-only"> unread</span></x-filament::badge>
                                        @endif
                                    </span>
                                </span>
                            </a>
                        </li>
                    @endforeach
                </ul>

                @if ($hasMore)
                    <x-filament::link tag="button" wire:click="showMore" class="mt-3">Show more</x-filament::link>
                @endif
            </x-filament::section>

            @if ($blocked->isNotEmpty())
                <x-filament::section compact heading="People you blocked">
                    <ul class="space-y-2">
                        @foreach ($blocked as $blockedPerson)
                            <li wire:key="blocked-{{ $blockedPerson->id }}" class="flex items-center justify-between gap-3 text-sm">
                                <span class="truncate">{{ $blockedPerson->name }}</span>
                                <x-filament::link tag="button" wire:click="unblock({{ $blockedPerson->id }})" :aria-label="'Unblock '.$blockedPerson->name">Unblock</x-filament::link>
                            </li>
                        @endforeach
                    </ul>
                </x-filament::section>
            @endif
        </nav>

        <div @class(['min-w-0', 'max-lg:hidden' => ! $hasPane])>
            <x-filament::section>
                @if ($hasPane)
                    <div class="space-y-4">
                        <header class="flex items-center gap-3 border-b border-gray-200 pb-4 dark:border-white/10">
                            <x-filament::icon-button wire:click="close" icon="heroicon-o-arrow-left" color="gray" label="All messages" class="lg:hidden" />
                            <x-member-avatar :member="$person ?? $other ?? new \App\Models\User(['name' => '?'])" class="size-10 text-sm" />
                            <h2 class="min-w-0 flex-1 truncate text-base font-semibold text-gray-950 dark:text-white">
                                <x-person-name :person="$person ?? $other" />
                            </h2>
                            @if ($other)
                                @if ($isBlocked)
                                    <x-filament::button wire:click="unblock({{ $other->id }})" size="sm" color="gray">Unblock</x-filament::button>
                                @else
                                    <x-filament::button wire:click="block" wire:confirm="Block {{ $name }}? Neither of you can write here until you unblock them." size="sm" color="gray" icon="heroicon-o-no-symbol">Block</x-filament::button>
                                @endif
                            @endif
                        </header>

                        @if ($open)
                            @if ($isBlocked)
                                <p class="text-sm text-gray-700 dark:text-gray-300">You blocked {{ $name }}. Neither of you can write here.</p>
                            @endif

                            <livewire:message-thread :subject="$open" :key="'thread-'.$open->id.($isBlocked ? '-blocked' : '')" />
                            <p class="text-xs text-gray-500 dark:text-gray-400">Only the two of you can read this. If you report a message, an organizer sees that one message.</p>
                        @elseif ($takesMessages)
                            <form wire:submit="send" class="space-y-3">
                                @include('filament.member.messages.field', ['model' => 'body', 'label' => 'Your message', 'rows' => 5])
                                <p class="text-xs text-gray-500 dark:text-gray-400">They get it by email and can answer from there. Neither of you sees the other's address.</p>
                                <x-filament::button type="submit" icon="heroicon-o-paper-airplane">Send</x-filament::button>
                            </form>
                        @else
                            <p class="text-sm text-gray-700 dark:text-gray-300">{{ $person->name }} is not taking messages.</p>
                        @endif
                    </div>
                @else
                    <div class="flex flex-col items-center gap-3 py-16 text-center text-sm text-gray-500 dark:text-gray-400">
                        <x-filament::icon icon="heroicon-o-chat-bubble-left-right" class="size-10" />
                        <p>{{ $conversations->isEmpty() ? 'Find a member to write to.' : 'Pick a conversation to read it.' }}</p>
                    </div>
                @endif
            </x-filament::section>
        </div>
    </div>
</x-filament-panels::page>
