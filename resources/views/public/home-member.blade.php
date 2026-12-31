@use('App\Enums\Feature')
@use('App\Support\Attendees')
@php($next = $home->nextEvent())
@php($jobs = $home->handsNeeded())
@php($questions = $home->questions())
@php($posts = $home->recentPosts())
@php($comments = $home->conversations())
@php($news = $home->news())

<x-layouts.public>
    <section class="flex flex-wrap items-center justify-between gap-4 py-8">
        <flux:heading size="xl" level="1">Hello, {{ $user->name }}</flux:heading>
        @if (Feature::Posts->enabled())
            <flux:button variant="primary" icon="plus" :href="route('posts.create')" wire:navigate>Show, tell or ask</flux:button>
        @endif
    </section>

    <div class="grid gap-8 lg:grid-cols-3">
        <div class="space-y-10 lg:col-span-2">
            @if ($questions->isNotEmpty())
                <section class="space-y-3">
                    <div class="flex items-end justify-between">
                        <flux:heading size="lg" level="2">Can you help?</flux:heading>
                        <flux:link :href="route('posts.index', ['open' => 1])" wire:navigate>All open questions</flux:link>
                    </div>
                    <ul class="divide-y divide-zinc-200 rounded-lg border border-zinc-200 bg-white dark:divide-zinc-700 dark:border-zinc-700 dark:bg-zinc-800">
                        @foreach ($questions as $question)
                            @php($answers = $question->conversation?->comments_count ?? 0)
                            <li>
                                <a href="{{ $question->url() }}" wire:navigate class="block space-y-1 p-4 hover:bg-zinc-50 dark:hover:bg-zinc-700">
                                    <span class="block font-medium">{{ $question->title }}</span>
                                    <flux:text size="sm">
                                        {{ $question->author->name ?? 'A former member' }} · {{ $question->created_at->diffForHumans() }} · {{ $answers ? $answers.' '.str('comment')->plural($answers) : 'No answers yet' }}
                                        @if ($question->known_count)
                                            · <span class="font-medium text-accent-content">You know about this</span>
                                        @endif
                                    </flux:text>
                                </a>
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endif

            @if ($posts->isNotEmpty())
                <section class="space-y-3">
                    <div class="flex items-end justify-between">
                        <flux:heading size="lg" level="2">New from members</flux:heading>
                        <flux:link :href="route('posts.index')" wire:navigate>All posts</flux:link>
                    </div>
                    <div class="grid gap-4 sm:grid-cols-2">
                        @foreach ($posts as $post)
                            <x-post-card :$post />
                        @endforeach
                    </div>
                </section>
            @endif

            @if ($comments->isNotEmpty())
                <section class="space-y-3">
                    <flux:heading size="lg" level="2">People are talking about</flux:heading>
                    <ul class="space-y-4">
                        @foreach ($comments as $comment)
                            <li>
                                <a href="{{ $comment->url() }}" wire:navigate class="group flex gap-3">
                                    <flux:avatar size="sm" circle :name="$comment->author->name ?? '?'" :src="$comment->author?->getFilamentAvatarUrl()" />
                                    <span class="min-w-0">
                                        <span class="block font-medium group-hover:underline">{{ $comment->conversation->subject->conversationTitle() }}</span>
                                        <flux:text class="line-clamp-2">{{ $comment->author->name ?? 'A former member' }}: {{ $comment->body ?: 'Shared a photo' }}</flux:text>
                                        <flux:text size="sm">{{ $comment->created_at->diffForHumans() }}</flux:text>
                                    </span>
                                </a>
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endif

            <section class="space-y-3">
                <div class="flex items-end justify-between">
                    <flux:heading size="lg" level="2">Upcoming events</flux:heading>
                    <flux:link :href="route('events.index')" wire:navigate>All events</flux:link>
                </div>
                <div class="grid gap-4 sm:grid-cols-2">
                    @forelse ($events as $event)
                        <x-event-card :$event />
                    @empty
                        <flux:text>No upcoming events yet.</flux:text>
                    @endforelse
                </div>
            </section>
        </div>

        <aside class="space-y-10 max-lg:order-first">
            @if ($next)
                <section class="space-y-3">
                    <flux:heading size="lg" level="2">Next up</flux:heading>
                    <a href="{{ route('events.show', $next) }}" wire:navigate class="block">
                        <flux:card class="space-y-3 transition hover:border-accent">
                            <div>
                                <flux:heading>{{ $next->title }}</flux:heading>
                                <flux:text>{{ \App\Support\EventTimes::for($next, $user)->short() }}</flux:text>
                            </div>
                            @if (Attendees::shownTo($user, $next) && ($attendees = Attendees::of($next))->going)
                                <div class="flex items-center gap-2">
                                    <flux:avatar.group>
                                        @foreach ($attendees->people->take(4) as $person)
                                            <flux:avatar size="xs" circle :name="$person->name" :src="$person->getFilamentAvatarUrl()" />
                                        @endforeach
                                    </flux:avatar.group>
                                    <flux:text size="sm">{{ $attendees->going }} going</flux:text>
                                </div>
                            @endif
                        </flux:card>
                    </a>
                </section>
            @endif

            @if ($jobs->isNotEmpty())
                <section class="space-y-3">
                    <flux:heading size="lg" level="2">Hands needed</flux:heading>
                    <ul class="space-y-4">
                        @foreach ($jobs as $job)
                            <li>
                                <a href="{{ $job->url() }}" class="group block">
                                    <span class="block font-medium group-hover:underline">{{ $job->title }}</span>
                                    <flux:text size="sm">{{ $job->event->title }}, {{ \App\Support\EventTimes::for($job->event, $user)->short() }}</flux:text>
                                </a>
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endif

            @if ($news->isNotEmpty())
                <section class="space-y-3">
                    <div class="flex items-end justify-between">
                        <flux:heading size="lg" level="2">News</flux:heading>
                        <flux:link :href="route('news.index')" wire:navigate>All news</flux:link>
                    </div>
                    <ul class="space-y-4">
                        @foreach ($news as $item)
                            <li>
                                <a href="{{ route('news.show', $item) }}" wire:navigate class="group block">
                                    <span class="block font-medium group-hover:underline">{{ $item->title }}</span>
                                    <flux:text size="sm">{{ $item->published_at->format('M j, Y') }}@if ($label = $item->privacyLabel()) · {{ $label }}@endif</flux:text>
                                </a>
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endif
        </aside>
    </div>
</x-layouts.public>
