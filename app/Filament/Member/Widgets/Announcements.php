<?php

namespace App\Filament\Member\Widgets;

use App\Models\Announcement;
use Filament\Facades\Filament;
use Filament\Widgets\Widget;

/**
 * The latest announcements, members-only ones included.
 */
class Announcements extends Widget
{
    protected static ?int $sort = 2;

    protected static bool $isLazy = false;

    protected string $view = 'filament.member.widgets.announcements';

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        return [
            'announcements' => Announcement::published()
                ->visibleTo(Filament::auth()->user())
                ->with('lists')
                ->latest('published_at')
                ->limit(4)
                ->get(),
        ];
    }
}
