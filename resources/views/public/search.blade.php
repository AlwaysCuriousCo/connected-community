@php($perSection = \App\Support\SiteSearch::PER_SECTION)

<x-layouts.public title="Search">
    <div class="max-w-3xl space-y-8 py-8">
        <div class="space-y-4">
            <flux:heading size="xl" level="1">Search</flux:heading>
            <form method="GET" action="{{ route('search') }}" role="search" class="flex gap-2">
                <flux:input type="search" name="q" :value="$text" icon="magnifying-glass" aria-label="What are you looking for?" placeholder="What are you looking for?" maxlength="200" :autofocus="$text === ''" />
                <flux:button type="submit" variant="primary">Search</flux:button>
            </form>
        </div>

        @if (! $isEmpty && $sections === [])
            <flux:text>
                Nothing found for "{{ $text }}". Try fewer or other words.
                @guest Members find more here after signing in. @endguest
            </flux:text>
        @endif

        @foreach ($sections as $heading => $rows)
            <section class="space-y-3">
                <flux:heading size="lg" level="2">{{ $heading }}</flux:heading>
                <ul class="divide-y divide-zinc-200 rounded-lg border border-zinc-200 bg-white dark:divide-zinc-700 dark:border-zinc-700 dark:bg-zinc-800">
                    @foreach ($rows->take($perSection) as $row)
                        <li>
                            <a href="{{ $row['url'] }}" class="block space-y-1 p-4 hover:bg-zinc-50 dark:hover:bg-zinc-700">
                                <span class="font-medium">{{ $row['title'] }}</span>
                                @if ($row['detail'] !== '')
                                    <flux:text size="sm" class="break-words">{{ $row['detail'] }}</flux:text>
                                @endif
                            </a>
                        </li>
                    @endforeach
                </ul>
                @if ($rows->count() > $perSection)
                    <flux:text size="sm">There is more. Add a word to narrow it down.</flux:text>
                @endif
            </section>
        @endforeach
    </div>
</x-layouts.public>
