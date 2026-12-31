<section id="conversation" aria-label="Conversation" class="space-y-4">
    @if ($isOpen)
        <div
            x-data="{ toEnd() { this.$nextTick(() => this.$el.scrollTop = this.$el.scrollHeight) } }"
            {{-- A link in an email names one message, and the browser goes there by itself. --}}
            x-init="location.hash.startsWith('#comment-') ? document.querySelector(location.hash)?.scrollIntoView({ block: 'center' }) : toEnd()"
            x-on:{{ \App\Livewire\MessageThread::CHANGED }}.window="toEnd()"
            tabindex="0"
            role="log"
            aria-label="Messages"
            class="max-h-[50vh] space-y-4 overflow-y-auto pe-1"
        >
            @if ($count > $comments->count())
                <div class="text-center">
                    <x-filament::link tag="button" wire:click="showEarlier">Show earlier messages</x-filament::link>
                </div>
            @endif

            @foreach ($comments as $comment)
                @php($isMine = $comment->isBy($user))
                <div wire:key="comment-{{ $comment->id }}" id="comment-{{ $comment->id }}" @class(['flex flex-col gap-1', 'items-end' => $isMine, 'items-start' => ! $isMine])>
                    @if ($editing === $comment->id)
                        <form wire:submit="saveEdit" class="w-full space-y-2">
                            @include('filament.member.messages.field', ['model' => 'edit', 'label' => 'Edit your message'])
                            <x-filament::button type="submit" size="sm">Save</x-filament::button>
                            <x-filament::button wire:click="$set('editing', null)" size="sm" color="gray">Cancel</x-filament::button>
                        </form>
                    @elseif ($comment->body !== '')
                        <div @class([
                            'max-w-[85%] rounded-2xl px-4 py-2 text-sm leading-relaxed break-words text-gray-950 dark:text-white',
                            'bg-primary-100 dark:bg-primary-900' => $isMine,
                            'bg-gray-100 dark:bg-white/10' => ! $isMine,
                        ])>
                            <span class="sr-only">{{ $isMine ? 'You' : ($comment->author->name ?? 'A former member') }}:</span>
                            {{ $comment->html() }}
                        </div>
                    @endif

                    @if ($comment->media->isNotEmpty())
                        <div class="flex max-w-[85%] flex-wrap gap-2">
                            @foreach ($comment->media as $photo)
                                @php($photoUrl = route('comments.photo', [$comment, $photo->id]))
                                <a href="{{ $photoUrl }}" target="_blank"><img src="{{ $photoUrl }}?small=1" alt="Photo from {{ $isMine ? 'you' : ($comment->author->name ?? 'a former member') }}" loading="lazy" class="h-40 rounded-lg object-cover"></a>
                            @endforeach
                        </div>
                    @endif

                    <div class="flex flex-wrap items-center gap-x-3 px-1 text-xs text-gray-500 dark:text-gray-400">
                        <time datetime="{{ $comment->created_at->toIso8601String() }}" title="{{ $comment->created_at->timezone($user->displayTimezone())->format('F j, Y g:i A') }}">{{ $comment->created_at->diffForHumans() }}</time>
                        @if ($comment->edited_at)
                            <span>edited</span>
                        @endif
                        @if ($comment->isHidden())
                            <span class="text-danger-600 dark:text-danger-400">Hidden by an organizer</span>
                        @endif
                        @if ($isMine && $canWrite)
                            <button type="button" wire:click="startEdit({{ $comment->id }})" class="hover:underline">Edit</button>
                        @endif
                        @if ($isMine)
                            <button type="button" wire:click="remove({{ $comment->id }})" wire:confirm="Delete this message?" class="hover:underline">Delete</button>
                        @else
                            <button type="button" wire:click="$set('reporting', {{ $comment->id }})" class="hover:underline">Report</button>
                        @endif
                    </div>

                    @if ($reporting === $comment->id)
                        <form wire:submit="sendReport" class="w-full space-y-2">
                            @include('filament.member.messages.field', ['model' => 'report', 'label' => 'What is wrong with it? (optional) Only organizers see this.', 'rows' => 2])
                            <x-filament::button type="submit" size="sm">Send report</x-filament::button>
                            <x-filament::button wire:click="$set('reporting', null)" size="sm" color="gray">Cancel</x-filament::button>
                        </form>
                    @endif
                </div>
            @endforeach
        </div>

        @if (session('conversation'))
            <p role="status" class="text-sm font-medium text-gray-950 dark:text-white">{{ session('conversation') }}</p>
        @endif

        @if ($canWrite && ! $isLocked)
            <form wire:submit="post" class="space-y-3 border-t border-gray-200 pt-4 dark:border-white/10">
                @include('filament.member.messages.field', ['model' => 'body', 'label' => 'Your message'])

                @if ($photos)
                    <div class="flex flex-wrap gap-2">
                        @foreach ($photos as $index => $photo)
                            <x-filament::badge wire:key="photo-{{ $index }}" color="gray">
                                {{ str($photo->getClientOriginalName())->limit(24) }}
                                <button type="button" wire:click="removePhoto({{ $index }})" aria-label="Remove photo" class="ms-1">&times;</button>
                            </x-filament::badge>
                        @endforeach
                    </div>
                @endif
                @foreach ([...$errors->get('photos'), ...\Illuminate\Support\Arr::flatten($errors->get('photos.*'))] as $error)
                    <p role="alert" class="text-sm text-danger-600 dark:text-danger-400">{{ $error }}</p>
                @endforeach

                <div class="flex flex-wrap items-center gap-2">
                    <x-filament::button type="submit" icon="heroicon-o-paper-airplane" wire:target="photos,post">Send</x-filament::button>
                    @if (\App\Models\LibraryItem::acceptsFiles())
                        <x-filament::button tag="label" color="gray" icon="heroicon-o-photo" wire:target="photos" class="cursor-pointer">
                            Add photos
                            <input type="file" wire:model="photos" accept="image/jpeg,image/png,image/webp" multiple class="sr-only">
                        </x-filament::button>
                    @endif
                </div>
            </form>
        @endif
    @endif
</section>
