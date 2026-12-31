<?php

namespace App\Filament\Community\Widgets;

use App\Enums\Feature;
use App\Support\CommunityHealth;
use Filament\Widgets\Widget;
use Illuminate\Support\Collection;

/**
 * What a community manager could do today. See CommunityHealth.
 */
class NeedsAttention extends Widget
{
    protected static ?int $sort = 0;

    protected string $view = 'filament.widgets.needs-attention';

    protected int|string|array $columnSpan = 'full';

    /** Location managers share this panel, but look after their own events only. */
    public static function canView(): bool
    {
        return Feature::CommunityHealth->enabled() && (bool) auth()->user()?->managesCommunity();
    }

    /**
     * @return array{sections: array<string, array{advice: string, rows: Collection<int, array{title: string, url: string, detail: string}>}>}
     */
    protected function getViewData(): array
    {
        return ['sections' => (new CommunityHealth)->sections()];
    }
}
