<x-filament-widgets::widget>
    <x-filament::section heading="Announcements">
        <x-slot name="afterHeader">
            <x-filament::link :href="route('news.index')">View all</x-filament::link>
        </x-slot>

        <ul class="divide-y divide-gray-200 dark:divide-white/10">
            @forelse ($announcements as $announcement)
                <li class="py-4 first:pt-0 last:pb-0">
                    <a href="{{ route('news.show', $announcement) }}" class="group block space-y-1">
                        <span class="block text-sm text-gray-500 dark:text-gray-400">
                            {{ $announcement->published_at->format('M j, Y') }} · {{ $announcement->is_public ? $announcement->type->getLabel() : 'Members only' }}
                        </span>
                        <span class="block text-base font-semibold text-gray-950 group-hover:underline dark:text-white">{{ $announcement->title }}</span>
                        @if ($announcement->summary)
                            <span class="line-clamp-2 text-sm text-gray-600 dark:text-gray-300">{{ $announcement->summary }}</span>
                        @endif
                    </a>
                </li>
            @empty
                <li class="text-sm text-gray-500 dark:text-gray-400">No announcements yet.</li>
            @endforelse
        </ul>
    </x-filament::section>
</x-filament-widgets::widget>
