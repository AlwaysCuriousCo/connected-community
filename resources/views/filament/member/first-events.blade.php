<div class="space-y-4">
    @if ($events->isEmpty())
        <p class="text-sm text-gray-600 dark:text-gray-300">Nothing is planned right now. We will let you know when something is.</p>
    @else
        <p class="text-sm text-gray-600 dark:text-gray-300">You do not need to know anyone or bring anything. Pick one that suits you.</p>
        <ul class="grid gap-3 md:grid-cols-3">
            @foreach ($events as $event)
                <li>
                    <a href="{{ route('events.show', $event) }}" class="block h-full space-y-1 rounded-lg border border-gray-200 p-4 hover:border-primary-500 dark:border-white/10">
                        <span class="block font-semibold text-gray-950 dark:text-white">{{ $event->title }}</span>
                        <span class="block text-sm text-gray-600 dark:text-gray-300">{{ \App\Support\EventTimes::for($event, auth()->user())->short() }}</span>
                    </a>
                </li>
            @endforeach
        </ul>
    @endif
</div>
