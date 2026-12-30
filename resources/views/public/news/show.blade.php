<x-layouts.public :title="$announcement->title">
    <x-slot:head>
        <x-share-meta
            :title="$announcement->title"
            :url="route('news.show', $announcement)"
            :description="$announcement->summary"
            :body="$announcement->body"
            :image="$announcement->coverUrl()"
        />
    </x-slot:head>

    <article class="max-w-3xl space-y-4 py-8">
        <x-cover banner icon="newspaper" :url="$announcement->coverUrl()" />
        <flux:text size="sm">{{ $announcement->published_at->format('F j, Y') }} · {{ $announcement->privacyLabel() ?? $announcement->type->getLabel() }}</flux:text>
        <flux:heading size="xl" level="1">{{ $announcement->title }}</flux:heading>

        <div class="space-y-4 leading-relaxed [&_a]:underline [&_ul]:list-disc [&_ul]:ps-6">
            {!! str($announcement->body)->sanitizeHtml() !!}
        </div>

        <livewire:poll-box :subject="$announcement" />

        @if (\App\Enums\Feature::Conversations->enabled() && $announcement->hasOpenAudience())
            <livewire:conversation-thread :subject="$announcement" />
        @endif
    </article>
</x-layouts.public>
