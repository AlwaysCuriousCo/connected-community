<?php

namespace App\Filament\Community\Widgets;

use App\Enums\Role;
use Filament\Facades\Filament;
use Filament\Widgets\Widget;
use Illuminate\Support\Collection;
use Livewire\Attributes\Locked;
use Storyfeed\Facades\Storyfeed;
use Storyfeed\Support\FeedItem;

/**
 * What has been happening, newest first. For staff: it names members-only
 * events, resources waiting for review and everyone who registers.
 */
class CommunityActivity extends Widget
{
    private const PAGE_SIZE = 15;

    protected static ?int $sort = 1;

    protected string $view = 'filament.community.widgets.community-activity';

    protected int|string|array $columnSpan = 'full';

    #[Locked]
    public int $limit = self::PAGE_SIZE;

    /** Asked here as well as at the panel door, which may open to people who should not see everyone. */
    public static function canView(): bool
    {
        return (bool) Filament::auth()->user()?->hasAnyRole(Role::panels()['community']);
    }

    public function showMore(): void
    {
        $this->limit += self::PAGE_SIZE;
    }

    /**
     * @return array{stories: Collection<int, FeedItem>, hasMore: bool}
     */
    protected function getViewData(): array
    {
        $stories = Storyfeed::feed()->limit($this->limit + 1)->get();

        return [
            'stories' => $stories->take($this->limit),
            'hasMore' => $stories->count() > $this->limit,
        ];
    }
}
