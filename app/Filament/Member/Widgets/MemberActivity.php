<?php

namespace App\Filament\Member\Widgets;

use App\Enums\Feature;
use App\Filament\Widgets\ActivityFeed;
use App\Support\MemberFeed;
use Filament\Facades\Filament;
use Storyfeed\FeedBuilder;

/**
 * The stories this member may see; MemberFeed decides which.
 */
class MemberActivity extends ActivityFeed
{
    protected static ?int $sort = 3;

    public static function canView(): bool
    {
        return Feature::ActivityFeed->enabled() && Filament::auth()->user() !== null;
    }

    protected function feed(): FeedBuilder
    {
        return MemberFeed::visibleTo(Filament::auth()->user());
    }

    protected function emptyMessage(): string
    {
        return 'Nothing yet. New events, news, resources and members will show up here.';
    }

    protected function timezone(): string
    {
        return Filament::auth()->user()->displayTimezone();
    }
}
