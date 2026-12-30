<?php

namespace App\Enums;

use App\Models\Setting;
use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;
use Filament\Support\Icons\Heroicon;

/**
 * The ways the public events page can show events. An admin picks which one
 * opens first; see App\Filament\Admin\Pages\ManageSettings.
 */
enum EventView: string implements HasIcon, HasLabel
{
    case List = 'list';
    case Cards = 'cards';
    case Calendar = 'calendar';

    private const SETTING = 'events.default_view';

    public static function default(): self
    {
        return self::tryFrom((string) Setting::get(self::SETTING)) ?? self::Cards;
    }

    public function makeDefault(): void
    {
        Setting::set(self::SETTING, $this->value);
    }

    public function getLabel(): string
    {
        return $this->name;
    }

    public function getIcon(): Heroicon
    {
        return match ($this) {
            self::List => Heroicon::OutlinedListBullet,
            self::Cards => Heroicon::OutlinedSquares2x2,
            self::Calendar => Heroicon::OutlinedCalendarDays,
        };
    }

    /** The same icon by the name Flux knows it by. */
    public function fluxIcon(): string
    {
        return match ($this) {
            self::List => 'list-bullet',
            self::Cards => 'squares-2x2',
            self::Calendar => 'calendar-days',
        };
    }
}
