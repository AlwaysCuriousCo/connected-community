<?php

namespace App\Filament\Widgets;

use Filament\Widgets\Widget;
use Illuminate\Support\Collection;
use Livewire\Attributes\Locked;
use Storyfeed\FeedBuilder;
use Storyfeed\Support\FeedItem;

/**
 * What has been happening, newest first. Each panel decides whose stories.
 */
abstract class ActivityFeed extends Widget
{
    private const PAGE_SIZE = 15;

    protected string $view = 'filament.widgets.activity-feed';

    protected int|string|array $columnSpan = 'full';

    #[Locked]
    public int $limit = self::PAGE_SIZE;

    abstract protected function feed(): FeedBuilder;

    abstract protected function emptyMessage(): string;

    public function showMore(): void
    {
        $this->limit += self::PAGE_SIZE;
    }

    /**
     * @return array{stories: Collection<int, FeedItem>, hasMore: bool, emptyMessage: string, timezone: string}
     */
    protected function getViewData(): array
    {
        $stories = $this->feed()->limit($this->limit + 1)->get();

        return [
            'stories' => $stories->take($this->limit),
            'hasMore' => $stories->count() > $this->limit,
            'emptyMessage' => $this->emptyMessage(),
            'timezone' => $this->timezone(),
        ];
    }

    /** Staff screens stay on the community's clock. */
    protected function timezone(): string
    {
        return config('app.timezone');
    }
}
