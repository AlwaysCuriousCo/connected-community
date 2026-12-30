<?php

namespace App\Filament\Community\Widgets;

use App\Enums\Role;
use App\Filament\Widgets\ActivityFeed;
use Filament\Facades\Filament;
use Storyfeed\Facades\Storyfeed;
use Storyfeed\FeedBuilder;

/**
 * Every story, for staff: it names members-only events, resources waiting
 * for review and everyone who registers. Members get MemberActivity.
 */
class CommunityActivity extends ActivityFeed
{
    protected static ?int $sort = 1;

    /** Asked here as well as at the panel door, which may open to people who should not see everyone. */
    public static function canView(): bool
    {
        return (bool) Filament::auth()->user()?->hasAnyRole(Role::panels()['community']);
    }

    protected function feed(): FeedBuilder
    {
        return Storyfeed::feed();
    }

    protected function emptyMessage(): string
    {
        return 'Nothing yet. New registrations, events, news, resources and members will show up here.';
    }
}
