<x-filament-widgets::widget>
    <x-filament::section heading="What needs you">
        @if ($sections === [])
            <p class="text-sm text-gray-500 dark:text-gray-400">Nothing right now. Questions have replies, new members were greeted and events are filling up.</p>
        @endif

        <div class="grid gap-x-8 gap-y-6 md:grid-cols-2 xl:grid-cols-3">
            @foreach ($sections as $heading => $section)
                <div class="min-w-0">
                    <h3 class="text-sm font-semibold text-gray-950 dark:text-white">{{ $heading }}</h3>
                    <p class="text-sm text-gray-500 dark:text-gray-400">{{ $section['advice'] }}</p>
                    <ul class="mt-2 divide-y divide-gray-200 dark:divide-white/10">
                        @foreach ($section['rows'] as $row)
                            <li>
                                <a href="{{ $row['url'] }}" class="block py-2 hover:underline">
                                    <span class="block truncate text-sm font-medium text-gray-950 dark:text-white">{{ $row['title'] }}</span>
                                    <span class="block text-xs text-gray-500 dark:text-gray-400">{{ $row['detail'] }}</span>
                                </a>
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endforeach
        </div>
    </x-filament::section>
</x-filament-widgets::widget>
