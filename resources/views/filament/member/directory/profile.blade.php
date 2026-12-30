@php
    use App\Support\EventTimes;
    use App\Support\MemberText;

    $member = $profile->member;
    $groups = $profile->termGroups();
    $photos = $profile->photos();
    $lists = array_filter([
        'Recent posts' => $profile->posts(),
        'Questions they solved' => $profile->solved(),
    ], fn ($posts) => $posts->isNotEmpty());
    $events = $profile->events();
@endphp

<div class="space-y-6 text-sm text-gray-700 dark:text-gray-300">
    @if (filled($member->bio))
        <div class="text-base break-words">{{ MemberText::html($member->bio) }}</div>
    @endif

    @foreach ($groups as $group)
        <section class="space-y-2">
            <h3 class="font-semibold text-gray-950 dark:text-white">{{ $group['label'] }}</h3>
            <div class="flex flex-wrap gap-2">
                @foreach ($group['terms'] as $term)
                    @if ($term['url'])
                        <x-filament::badge tag="a" :href="$term['url']" title="Everyone with {{ $term['name'] }}">{{ $term['name'] }}</x-filament::badge>
                    @else
                        <x-filament::badge>{{ $term['name'] }}</x-filament::badge>
                    @endif
                @endforeach
            </div>
        </section>
    @endforeach

    @if ($photos)
        <section class="space-y-2">
            <h3 class="font-semibold text-gray-950 dark:text-white">Gallery</h3>
            @include('filament.member.directory.gallery', ['photos' => $photos])
        </section>
    @endif

    @foreach ($lists as $heading => $posts)
        <section class="space-y-2">
            <h3 class="font-semibold text-gray-950 dark:text-white">{{ $heading }}</h3>
            <ul class="space-y-2">
                @foreach ($posts as $post)
                    <li>
                        <a href="{{ $post->url() }}" class="font-medium text-primary-600 hover:underline dark:text-primary-400">{{ $post->title }}</a>
                        <span class="text-gray-500 dark:text-gray-400">· {{ $post->type->name }} · {{ $post->created_at->diffForHumans() }}</span>
                    </li>
                @endforeach
            </ul>
        </section>
    @endforeach

    @if ($events->isNotEmpty())
        <section class="space-y-2">
            <h3 class="font-semibold text-gray-950 dark:text-white">Going to</h3>
            <ul class="space-y-2">
                @foreach ($events as $event)
                    <li>
                        <a href="{{ route('events.show', $event) }}" class="font-medium text-primary-600 hover:underline dark:text-primary-400">{{ $event->title }}</a>
                        <span class="text-gray-500 dark:text-gray-400">· {{ EventTimes::for($event, auth()->user())->short() }}</span>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    @if (blank($member->bio) && $groups->isEmpty() && ! $photos && ! $lists && $events->isEmpty())
        <p>{{ $member->name }} has not added anything to their profile yet.</p>
    @endif
</div>
