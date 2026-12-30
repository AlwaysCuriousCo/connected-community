<section id="conversation" aria-label="Conversation" class="space-y-4 border-t border-zinc-200 pt-6 dark:border-zinc-700">
    @if ($canReactToSubject)
        <x-reactions :$subject />
    @endif

    <div @class(['flex flex-wrap items-center justify-between gap-2', 'sr-only' => $isPrivate])>
        <flux:heading size="lg" level="2">Conversation @if ($count)<span class="font-normal text-zinc-500">{{ $count }}</span>@endif</flux:heading>
        @if ($isOpen && $count && ! $isPrivate)
            <flux:button wire:click="toggleFollowing" size="sm" variant="ghost" :icon="$isFollowing ? 'bell-slash' : 'bell'">
                {{ $isFollowing ? 'Stop following' : 'Follow' }}
            </flux:button>
        @endif
    </div>

    @if (! $isOpen)
        <flux:text>
            @guest
                <flux:link :href="route('sign-in', ['next' => str($subject->conversationUrl())->after(url('')).'#conversation'])">Sign in</flux:link> to read and join the conversation.
            @else
                {{ $user->hasVerifiedEmail() ? 'The conversation is for members.' : 'Verify your email address to read and join the conversation.' }}
            @endguest
        </flux:text>
    @else
        @if ($count > $comments->count())
            <flux:button wire:click="showEarlier" size="sm" variant="ghost">Show earlier comments</flux:button>
        @endif

        @foreach ($pinned as $comment)
            <a wire:key="pinned-{{ $comment->id }}" href="{{ $comment->url() }}" class="flex gap-3 rounded-lg border border-zinc-200 p-3 dark:border-zinc-700">
                <flux:icon :name="$comment->id === $answerId ? 'check-circle' : 'bookmark'" variant="mini" class="mt-1 shrink-0 text-zinc-500" />
                <span class="min-w-0"><span class="font-medium">{{ $comment->author->name ?? 'A former member' }}:</span> {{ str($comment->body ?: 'Photo')->limit(200) }}</span>
            </a>
        @endforeach

        <ol class="space-y-5">
            @foreach ($comments as $comment)
                <li wire:key="comment-{{ $comment->id }}" id="comment-{{ $comment->id }}" class="flex scroll-mt-24 gap-3 rounded-lg target:bg-zinc-100 dark:target:bg-zinc-800">
                    <flux:avatar size="sm" circle :name="$comment->author->name ?? '?'" :src="$comment->author?->getFilamentAvatarUrl()" />
                    <div class="min-w-0 flex-1 space-y-2">
                        <div class="flex items-center gap-2">
                            <span class="font-medium">{{ $comment->author->name ?? 'A former member' }}</span>
                            <flux:text size="sm">
                                <time datetime="{{ $comment->created_at->toIso8601String() }}" title="{{ $comment->created_at->timezone($user->displayTimezone())->format('F j, Y g:i A') }}">{{ $comment->created_at->diffForHumans() }}</time>
                                @if ($comment->edited_at) · edited @endif
                            </flux:text>
                            @if ($comment->id === $answerId)
                                <flux:badge size="sm" color="green" icon="check-circle">Solved it</flux:badge>
                            @endif
                            @if ($comment->isWaitingForReview())
                                <flux:badge size="sm" color="amber">Waiting for review</flux:badge>
                            @elseif ($comment->isHidden())
                                <flux:badge size="sm" color="red">Hidden by an organizer</flux:badge>
                            @elseif ($isManager && $comment->author?->isSuspended())
                                <flux:badge size="sm" color="red">Hidden: suspended account</flux:badge>
                            @endif
                                <flux:dropdown class="ms-auto">
                                    <flux:button size="xs" variant="ghost" icon="ellipsis-horizontal" aria-label="More" />
                                    <flux:menu>
                                        @if ($comment->isBy($user) && $canWrite)
                                            <flux:menu.item wire:click="startEdit({{ $comment->id }})" icon="pencil">Edit</flux:menu.item>
                                        @endif
                                        @if ($canMarkAnswer && ! $comment->isHidden())
                                            <flux:menu.item wire:click="toggleAnswer({{ $comment->id }})" icon="check-circle">{{ $comment->id === $answerId ? 'This did not solve it' : 'This solved it' }}</flux:menu.item>
                                        @endif
                                        @if ($isManager)
                                            <flux:menu.item wire:click="togglePin({{ $comment->id }})" icon="bookmark">{{ $comment->pinned_at ? 'Unpin' : 'Pin to the top' }}</flux:menu.item>
                                            @if ($comment->isHidden())
                                                <flux:menu.item wire:click="approve({{ $comment->id }})" icon="eye">Show to everyone</flux:menu.item>
                                            @else
                                                <flux:menu.item wire:click="hide({{ $comment->id }})" icon="eye-slash">Hide</flux:menu.item>
                                            @endif
                                        @elseif (! $comment->isBy($user))
                                            <flux:menu.item wire:click="$set('reporting', {{ $comment->id }})" icon="flag">Report</flux:menu.item>
                                        @endif
                                        @if ($comment->isBy($user) || $isManager)
                                            <flux:menu.item wire:click="remove({{ $comment->id }})" wire:confirm="Delete this comment?" icon="trash" variant="danger">Delete</flux:menu.item>
                                        @endif
                                    </flux:menu>
                                </flux:dropdown>
                        </div>

                        @if ($editing === $comment->id)
                            <form wire:submit="saveEdit" class="space-y-2">
                                <flux:textarea wire:model="edit" aria-label="Edit your comment" rows="3" />
                                <flux:error name="edit" />
                                <div class="flex gap-2">
                                    <flux:button type="submit" size="sm" variant="primary">Save</flux:button>
                                    <flux:button wire:click="$set('editing', null)" size="sm" variant="ghost">Cancel</flux:button>
                                </div>
                            </form>
                        @elseif ($comment->body !== '')
                            <div class="break-words leading-relaxed">{{ $comment->html() }}</div>
                        @endif

                        @if ($reporting === $comment->id)
                            <form wire:submit="sendReport" class="space-y-2">
                                <flux:textarea wire:model="report" label="What is wrong with it? (optional)" description="Only organizers see this." rows="2" />
                                <div class="flex gap-2">
                                    <flux:button type="submit" size="sm" variant="primary">Send report</flux:button>
                                    <flux:button wire:click="$set('reporting', null)" size="sm" variant="ghost">Cancel</flux:button>
                                </div>
                            </form>
                        @endif

                        @if ($comment->media->isNotEmpty())
                            <div class="flex flex-wrap gap-2">
                                @foreach ($comment->media as $photo)
                                    @php($photoUrl = route('comments.photo', [$comment, $photo->id]))
                                    <a href="{{ $photoUrl }}" target="_blank"><img src="{{ $photoUrl }}?small=1" alt="Photo from {{ $comment->author->name ?? 'a former member' }}" loading="lazy" class="h-40 rounded-lg object-cover"></a>
                                @endforeach
                            </div>
                        @endif

                        @if ($hasReactions && ! $comment->isHidden())
                            <x-reactions :subject="$comment" />
                        @endif
                    </div>
                </li>
            @endforeach
        </ol>

        @if (session('conversation'))
            <flux:callout icon="check-circle" :heading="session('conversation')" />
        @endif

        @if ($isLocked)
            <flux:callout icon="lock-closed" heading="This conversation is closed." />
        @endif

        @if (! $canWrite && ! $isPrivate)
            <flux:text>Join to write here.</flux:text>
        @endif

        @if ($canWrite && (! $isLocked || $isManager))
            <form
                wire:submit="post"
                class="space-y-3"
                x-data="{
                    people: [],
                    active: 0,
                    async suggest(field) {
                        const typed = field.value.slice(0, field.selectionStart).match(/(?:^|\s)@([^@\n]{1,30})$/);
                        const found = typed ? await $wire.people(typed[1]) : [];
                        this.people = typed && ! found.some(person => typed[1].startsWith(person.name + ' ')) ? found : [];
                        this.active = 0;
                    },
                    pick(person) {
                        const field = this.$refs.body;
                        const end = field.selectionStart;
                        const start = field.value.slice(0, end).lastIndexOf('@');
                        $wire.body = field.value.slice(0, start) + '@' + person.name + ' ' + field.value.slice(end);
                        $wire.mentions = [...new Set([...$wire.mentions, person.id])];
                        this.people = [];
                        this.$nextTick(() => { field.focus(); field.selectionStart = field.selectionEnd = start + person.name.length + 2; });
                    },
                }"
            >
                <div class="relative">
                    <flux:textarea
                        x-ref="body"
                        wire:model="body"
                        rows="3"
                        :label="$isPrivate ? 'Your message' : ($count ? 'Add to the conversation' : 'Start the conversation')"
                        :placeholder="$isPrivate ? null : 'Ask a question or share something. Type @ to mention someone.'"
                        x-on:input.debounce.250ms="suggest($event.target)"
                        x-on:keydown.escape="people = []"
                        x-on:keydown.arrow-down="if (people.length) { $event.preventDefault(); active = (active + 1) % people.length }"
                        x-on:keydown.arrow-up="if (people.length) { $event.preventDefault(); active = (active + people.length - 1) % people.length }"
                        x-on:keydown.enter="if (people.length) { $event.preventDefault(); pick(people[active]) }"
                    />
                    <ul x-show="people.length" x-cloak class="absolute z-10 mt-1 w-64 rounded-lg border border-zinc-200 bg-white p-1 shadow-lg dark:border-zinc-700 dark:bg-zinc-800">
                        <template x-for="(person, index) in people" :key="person.id">
                            <li><button type="button" x-on:click="pick(person)" x-text="person.name" class="w-full rounded px-3 py-2 text-start" :class="index === active && 'bg-zinc-100 dark:bg-zinc-700'"></button></li>
                        </template>
                    </ul>
                </div>

                <x-photo-picker :$photos>
                    <x-slot:before>
                        <flux:button type="submit" variant="primary" wire:loading.attr="disabled" wire:target="photos,post">{{ $isPrivate ? 'Send' : 'Post' }}</flux:button>
                    </x-slot:before>
                    @if ($isManager)
                        <flux:button wire:click="toggleLock" variant="ghost" class="ms-auto" :icon="$isLocked ? 'lock-open' : 'lock-closed'">{{ $isLocked ? 'Open it again' : 'Close conversation' }}</flux:button>
                    @endif
                </x-photo-picker>
            </form>
        @endif
    @endif
</section>
