<?php

namespace App\Support;

use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Panel;
use Filament\Support\Icons\Heroicon;

/**
 * Links between panels, shown in each panel's user menu. Who sees a link is
 * decided by User::canAccessPanel(), the same check that guards the panel.
 */
class PanelLinks
{
    /**
     * Pass to Panel::bootUsing(): by then every panel is registered, while
     * visibility waits until the menu renders and the user is known.
     */
    public static function addToUserMenu(Panel $panel): void
    {
        $panel->userMenuItems(
            collect(Filament::getPanels())
                ->except($panel->getId())
                ->map(fn (Panel $other): Action => Action::make("panel-{$other->getId()}")
                    ->label(static::label($other))
                    ->icon(static::icon($other))
                    ->url(fn (): ?string => $other->getUrl())
                    ->visible(fn (): bool => (bool) Filament::auth()->user()?->canAccessPanel($other)))
                ->all(),
        );
    }

    public static function label(Panel $panel): string
    {
        return $panel->getId() === 'member' ? 'My account' : str($panel->getId())->headline().' panel';
    }

    protected static function icon(Panel $panel): Heroicon
    {
        return match ($panel->getId()) {
            'member' => Heroicon::OutlinedUser,
            'community' => Heroicon::OutlinedUserGroup,
            'finance' => Heroicon::OutlinedBanknotes,
            'admin' => Heroicon::OutlinedCog6Tooth,
            default => Heroicon::OutlinedSquares2x2,
        };
    }
}
